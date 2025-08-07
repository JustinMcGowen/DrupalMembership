<?php

namespace Drupal\membership\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Stripe\Stripe;
use Stripe\Price;
use Stripe\Product;

class StripeSetupService {

  protected $config;

  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->config = $config_factory->get('stripe.settings');
  }

  /**
   * Initialize Stripe API Key.
   */
  public function init() {
    $environment = $this->config->get('environment');
    $apiKey = $this->config->get('apikey.' . $environment . '.secret');
    Stripe::setApiKey($apiKey);
  }
  
  public function getPriceData(string $price_id) {
    try {
      $this->init();
      $price = Price::retrieve($price_id);
    
      // Optionally, also retrieve the associated product
      $product = Product::retrieve($price->product);
    
      return [
        'id' => $price->id,
        'nickname' => $price->nickname ?? $product->name ?? '',
        'amount' => $price->unit_amount / 100, // Convert from cents to dollars
        'currency' => strtoupper($price->currency),
        'interval' => $price->recurring->interval ?? null,
      ];
    }
    catch (\Exception $e) {
      \Drupal::logger('membership')->error('Stripe error retrieving price @id: @message', [
        '@id' => $price_id,
        '@message' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

}