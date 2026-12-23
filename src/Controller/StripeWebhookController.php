<?php

namespace Drupal\membership\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Stripe\Stripe;
use Stripe\Webhook;

class StripeWebhookController extends ControllerBase {

  protected $config;
  protected $config_factory;

  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->config = $config_factory->get('stripe.settings');
  }

  public function handleWebhook(Request $request) {
    $payload = $request->getContent();
    $sig_header = $request->headers->get('stripe-signature');
    $environment = $this->config->get('environment');
    $apiKey = $this->config->get('apikey.' . $environment . '.secret');
    $endpoint_secret = $this->config->get("apikey.$environment.webhook");
    Stripe::setApiKey($apiKey);
            
    try {
      $event = Webhook::constructEvent($payload, $sig_header, $endpoint_secret);
    } catch(\UnexpectedValueException $e) {
      return new Response('Invalid payload', 400);
    } catch(\Stripe\Exception\SignatureVerificationException $e) {
      return new Response('Invalid signature', 400);
    }

    switch ($event->type) {
      case 'invoice.paid':
        $session = $event->data->object;
        $this->processInvoicePayment($session);
        break;
      case 'invoice.payment_failed':
        $session = $event->data->object;
        $this->processInvoicePayment($session);
        break;
      default:
        \Drupal::logger('membership')->notice('Unhandled event type: @type', ['@type' => $event->type]);
    }

    return new Response('Webhook handled', 200);
  }
  
  public function createPaymentEntity($user_id, $invoice_id, $paid_through = null){
      if(!$paid_through){
        $paid_through = date('Y-m-d', strtotime('+1 year'));
      }
      try {
          $user = \Drupal\user\Entity\User::load($user_id);
          if (!$user) {
            \Drupal::logger('membership')->error('User with UID {uid} not found', ['uid' => $user_id]);
            return;
          }
          $invoice = \Stripe\Invoice::retrieve($invoice_id);
          $username = $user->getDisplayName();
          $year = date('Y');
          $membership_payment = \Drupal::entityTypeManager()->getStorage('membership_payment')->create([
              'user_id' => $user_id,
              'method' => 'stripe',
              'status' => $invoice->status == 'paid' ? 'succeeded' : 'failed',
              'label' => "$username $year Dues",
              'amount' => ((int)$invoice->total) / 100, // Stripe amounts are in cents.
              'currency' => $invoice->currency,
              'payment_timestamp' => \Drupal::time()->getRequestTime(),
              'paid_through' => $paid_through,
              'subscription_id' => $invoice->subscription,
              'invoice_id' => $invoice_id,
              'notes' => '',
            ]);
          $membership_payment->save();
        
          \Drupal::service('membership.role_sync')->updateUserRoles($user_id);
      } catch (\Exception $e) {
         \Drupal::logger('membership')->error('Error creating Payment Entity: {message}', [
           'message' => $e->getMessage(),
         ]);
      }
  }
  
  // Stripe invoices are created by a checkout session or renewal
  // subscription statuses can be active, unpaid (last invoice is outstanding)
  public function processInvoicePayment($session) {
  // create: evt_1SNM5QP0gaZti4XC1bh9f9u6
  // update: evt_1SNM6bP0gaZti4XCGniCpqel
  // new session: evt_1SO4NGP0gaZti4XCt6h0vXNV
    
    try {
      
      $invoice = \Stripe\Invoice::retrieve($session->id);

      // determine if invoice has subscription (determining if it is in membershipProducts is handed off to RoleSyncService)
      if (empty($invoice->subscription)) {
        \Drupal::logger('membership')->error('No subscription found in session {session_id}', ['session_id' => $session->id]);
        return;
      }
      $subscription_id = $invoice->subscription;
      $subscription = \Stripe\Subscription::retrieve($subscription_id);
      // \Drupal::logger('membership')->notice('Membership Products: {map}', ['map'=>json_encode($price_map)]);
            
      $paymentsManager = \Drupal::entityTypeManager()->getStorage('membership_payment');
      
      // a failed invoice exists for this event, update it to paid
      $invoice_payment_ids = $paymentsManager->getQuery()
        ->condition('invoice_id', $session->id)
        ->accessCheck(FALSE)
        ->execute();
      $payments = $paymentsManager->loadMultiple($invoice_payment_ids);
      foreach($payments as $payment){
        $payment->set('status', $invoice->status == 'paid' ? 'succeeded' : 'failed');
        $payment->save();
        // \Drupal::service('membership.role_sync')->updateUserRoles($payment->get('user_id')->value);
        \Drupal::service('membership.role_sync')->updateUserRoles($payment->get('user_id')->target_id);
      }
      if(!empty($invoice_payment_ids)){
        return; //we've updated our invoices to be paid, so we can conclude this function
      }
      
      // subscription covers one member UNLESS the metadata field is set on the purchased product
      $member_count = 1;
      if (isset($subscription->items->data) && count($subscription->items->data) == 1) {
        $product = \Stripe\Product::retrieve($subscription->items->data[0]->price->product);
        $member_count += isset($product->metadata->additional_user_count) ? (int)$product->metadata->additional_user_count : 0;
      } else {
        \Drupal::logger('membership')->error('Purchased Subscription: {sub} does not have one product associated with it', ['sub'=>$subscription_id]);      
        return;
      }
      //payment for this invoice does not exist yet, check if this is an existing subscription:
      $subscription_payment_ids = $paymentsManager->getQuery()
          ->condition('status', 'succeeded')
          ->condition('subscription_id', $subscription_id)
          ->sort('payment_timestamp', 'DESC')
          ->range(0, $member_count)
          ->accessCheck(FALSE)
          ->execute();
//       \Drupal::logger('membership')->error('Metadata: {inv}', ['inv' => json_encode($subscription_id)]);
      $payments = $paymentsManager->loadMultiple($subscription_payment_ids);
      $paid_user_ids = [];
      foreach($payments as $payment){
        $this->createPaymentEntity($payment->get('user_id')->target_id, $session->id, date('Y-m-d', strtotime($payment->get('paid_through')->value . '+1 year')));
      }
      if(!empty($subscription_payment_ids)){
        return; //we've created payments for an ongoing subscription, so we can conclude this function
      }   
      
      // if we are here, it must be a new subscription (or at least a new stripe subscription - so we will treat it as new)               
      $drupal_user_id = $subscription->metadata->drupal_user_id ?? NULL;
      $this->createPaymentEntity($drupal_user_id, $session->id);
      
      //check for additional user emails
      $checkout_session = \Stripe\Checkout\Session::all(['subscription' => $subscription_id, 'limit' => 1]);
      $user_manager = \Drupal::entityTypeManager()->getStorage('user');
      foreach($checkout_session->data[0]->custom_fields as $field){
        if (strpos($field->key, 'additional_user_') !== false) {
          $additional_user_email = $field->text->value;
          $user = $user_manager->loadByProperties(['mail'=>$additional_user_email]);
          if (!empty($user)) {
            $this->createPaymentEntity(array_keys($user)[0], $session->id);
          }
        }
      }
      
      // determine if invoice has subscription (determining if it is in membershipProducts is handed off to RoleSyncService)
      // check if subscription exists already in database
      // switch to create vs renew
      //   - payment with invoice_id exists (previously failed payment)
      //     - update payment (with success status)
      //   - payment with subscription exists (renewed subscription)
      //     - grab payments with same last payment_date
      //     - create new payments for each user +1yr from paid_through date
      //   - no payments exist (new)
      //     - see if additional users are on invoice (email included)
      //     - create linked user if doesn't exist
      //     - create new payment for each user
      // update membership roles

      
    } catch (\Exception $e) {
      \Drupal::logger('membership')->error('Error processing Stripe session {session_id}: {message}', [
        'session_id' => $session->id,
        'message' => $e->getMessage(),
      ]);
    }
  }
}