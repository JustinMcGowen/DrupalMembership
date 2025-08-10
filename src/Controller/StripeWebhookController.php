<?php

namespace Drupal\membership\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Stripe\Stripe;
use Stripe\Webhook;

class StripeWebhookController extends ControllerBase {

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
      case 'checkout.session.completed':
        $session = $event->data->object;
        $this->processCheckoutSession($session);
        break;

      // Handle other event types as needed
      default:
        \Drupal::logger('membership')->notice('Unhandled event type: @type', ['@type' => $event->type]);
    }

    return new Response('Webhook handled', 200);
  }
  
  public function processCheckoutSession($session) {
    
    try {
      if (empty($session->subscription)) {
        \Drupal::logger('membership')->error('No subscription found in session {session_id}', ['session_id' => $session->id]);
        return;
      }
      $subscription = \Stripe\Subscription::retrieve($session->subscription);
  
      $drupal_user_id = $subscription->metadata->drupal_user_id ?? NULL;
      $subscription_id = $subscription->id;
      $payment_intent_id = $session->payment_intent ?? NULL;
  
      if (!$drupal_user_id) {
        \Drupal::logger('membership')->error('No Drupal USER ID found in subscription metadata for subscription {subscription_id}', ['subscription_id' => $subscription_id]);
        return;
      }
  
      $user = \Drupal\user\Entity\User::load($drupal_user_id);
      if (!$user) {
        \Drupal::logger('membership')->error('User with UID {uid} not found', ['uid' => $drupal_user_id]);
        return;
      }
  
      $username = $user->getDisplayName();
      $year = date('Y');
      // 4. Create Membership Payment Entity.
      $membership_payment = \Drupal::entityTypeManager()->getStorage('membership_payment')->create([
        'user_id' => $drupal_user_id,
        'method' => 'stripe',
        'status' => 'succeeded',
        'label' => "$username $year Dues",
        'amount' => $session->amount_total / 100, // Stripe amounts are in cents.
        'currency' => $session->currency,
        'payment_timestamp' => \Drupal::time()->getRequestTime(),
        'paid_through' => date('Y-m-d', strtotime('+1 year')), // Example logic: 1-year membership.
        'subscription_id' => $subscription_id,
        'payment_intent_id' => $payment_intent_id,
        'notes' => '',
      ]);
      $membership_payment->save();
  
      \Drupal::service('membership.role_sync')->updateUserRoles($user_id);
  
    } catch (\Exception $e) {
      \Drupal::logger('membership')->error('Error processing Stripe session {session_id}: {message}', [
        'session_id' => $session->id,
        'message' => $e->getMessage(),
      ]);
    }
  }
}