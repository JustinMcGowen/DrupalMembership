<?php

namespace Drupal\membership\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\membership\Entity\Payment;
use Drupal\node\Entity\Node;
use Drupal\Core\Datetime\DrupalDateTime;

/**
 * Provides a 'Membership Info' Block.
 *
 * @Block(
 *   id = "membership_info_block",
 *   admin_label = @Translation("Membership Info Block")
 * )
 */
class MembershipInfoBlock extends BlockBase {

  public function build() {
    $current_user = \Drupal::currentUser();
  
    if ($current_user->isAnonymous()) {
      return ['#markup' => $this->t('Please log in to view your membership info.')];
    }
  
    // Load the latest payment.
    $payment_ids = \Drupal::entityQuery('membership_payment')
      ->condition('user_id', $current_user->id())
      ->condition('status', 'succeeded')
      ->sort('payment_timestamp', 'DESC')
      ->accessCheck(FALSE)
      ->range(0, 1)
      ->execute();
  
    $latest_payment = $payment_ids ? Payment::load(reset($payment_ids)) : NULL;
    $membership_status = 'none';
    $product_type = NULL;
    $paid_through = NULL;
    $next_payment_date = NULL;
  
    if ($latest_payment) {
      $paid_through = $latest_payment->get('paid_through')->value;
      $paid_through_date = is_numeric($paid_through) ? DrupalDateTime::createFromTimestamp((int) $paid_through) : new DrupalDateTime($paid_through);
      $today = new DrupalDateTime('today');
      $next_payment_date = clone $paid_through_date;
      $next_payment_date->modify('+1 day');
//       $product_type = $this->stripeService->getProductNameFromPriceId(
//         $latest_payment->get('stripe_price_id')->value
//       );
      $product_type = 'FIX**';
  
      if ($paid_through_date >= $today) {
        $membership_status = 'active';
      } elseif ($latest_payment->get('subscription_id')->value){
        $membership_status = 'expired';
      } else {
        $membership_status = 'cash_expired'; //user paid most recently with cash, so we can encourage to sign up with stripe now
      }
    }
  
    return [
      '#theme' => 'membership_info_block',
      '#latest_payment' => $latest_payment,
      '#membership_status' => $membership_status,
      '#product_type' => $product_type,
      '#paid_through' => $paid_through,
      '#next_payment_date' => $next_payment_date,
    ];
  }
  public function getCacheMaxAge() {
    return 0;
  }
}