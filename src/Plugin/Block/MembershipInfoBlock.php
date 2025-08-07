<?php

namespace Drupal\membership\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\membership\Entity\Payment;
use Drupal\node\Entity\Node;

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
      ->sort('payment_timestamp', 'DESC')
      ->accessCheck(FALSE)
      ->range(0, 1)
      ->execute();
    $latest_payment = $payment_ids ? Payment::load(reset($payment_ids)) : NULL;

    return [
      '#theme' => 'membership_info_block',
      '#latest_payment' => $latest_payment,
      '#attached' => ['library' => ['membership/membership_styles']],
    ];
  }
}