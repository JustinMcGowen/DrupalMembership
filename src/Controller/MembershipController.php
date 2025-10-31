<?php

namespace Drupal\membership\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Stripe\Stripe;
use Stripe\Checkout\Session as CheckoutSession;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\membership\Service\StripeSetupService;  //custom service for initializing Stripe object based on our environment + keys

class MembershipController extends ControllerBase {

  protected $stripeSetupService;

  public function __construct(StripeSetupService $stripe_service) {
    $this->stripeSetupService = $stripe_service;
  }  
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('membership.stripe_service')
    );
  }

  public function subscribePage() {
    $config = \Drupal::config('membership.settings');
    $parser = \Drupal::service('membership.price_role_mapping_parser');
    $price_map = $parser->parse($config->get('price_role_map'));
    $price_options = [];
    foreach ($price_map as $price_id => $role_list) {
      $price_data = $this->stripeSetupService->getPriceData($price_id);
      if ($price_data) {
        $price_options[$price_id] = $price_data;
      }
    }

    $build = [
      '#markup' => '<h2>Select a membership</h2>',
    ];

    foreach ($price_options as $price_id => $price_data) {
      $url = \Drupal\Core\Url::fromRoute('membership.create_checkout', ['price_id' => $price_id]);
      $link = \Drupal\Core\Link::fromTextAndUrl(ucfirst($price_data['nickname']) . ' ($' . number_format($price_data['amount'],2) . ')', $url)->toString();
      $build[] = ['#markup' => '<p>' . $link . '</p>'];
    }

    return $build;
  }

  public function createCheckout($price_id) {
    $user = \Drupal::currentUser();
    if ($user->isAnonymous()) {
      return new RedirectResponse('/user/login');
    }
    
    $this->stripeSetupService->init();
    $price = \Stripe\Price::retrieve($price_id);
    $product = \Stripe\Product::retrieve($price->product);
    
    $custom_fields = [
        [
          'key' => 'acquisition',
          'label' => ['type'=>'custom','custom' => 'How did you hear about us?',],
          'type' => 'text',
        ]
    ];
    if($product->metadata->additional_user_count){
      for ($i = 0; $i < (int)$product->metadata->additional_user_count; $i++) {
        $customFieldKey = 'additional_user_' . $i;
        $custom_fields[] = [
          'key' => $customFieldKey,
          'label' => ['type'=>'custom','custom' => 'Additional Member Email:',],
          'type' => 'text',
          'optional' => true,
        ];
      }
    }
    
    $checkout_session = CheckoutSession::create([
      'mode' => 'subscription',
      'line_items' => [[
        'price' => $price_id,
        'quantity' => 1,
      ]],
      'consent_collection' => [
        'terms_of_service' => 'required',  
      ],
      'custom_fields' => $custom_fields,
      'customer_email' => $user->getEmail(),
      'phone_number_collection' => [
        'enabled' => true,
      ],
      'subscription_data' => [
        'metadata' => [
          'drupal_user_id' => $user->id(),
        ],
      ],
      'success_url' => \Drupal::request()->getSchemeAndHttpHost() . '/membership/success',
      'cancel_url' => \Drupal::request()->getSchemeAndHttpHost() . '/membership/cancel',
    ]);

    return new TrustedRedirectResponse($checkout_session->url);
  }
  public function success() {
    return ['#markup' => '<h2>Thank you! Your payment was successful.</h2>'];
  }
  
  public function cancel() {
    return ['#markup' => '<h2>Payment was cancelled.</h2>'];
  }
}