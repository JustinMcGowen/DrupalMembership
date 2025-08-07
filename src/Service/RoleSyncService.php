<?php

namespace Drupal\membership\Service;

use Drupal\user\Entity\User;
use Drupal\membership\Entity\MembershipPayment;
use Drupal\Core\Datetime\DrupalDateTime;

class RoleSyncService {

  public function updateUserRoles($user_id = NULL) {
    $user_ids = [];
    
      if ($user_id) {
        // Only check a specific user.
        $user_ids[] = $user_id;
      }
      else {
        // Load ALL active users.
        $user_storage = \Drupal::entityTypeManager()->getStorage('user');
        $user_ids = $user_storage->getQuery()
          ->condition('status', 1)
          ->accessCheck(FALSE)
          ->execute();
      }
    
      $now = \Drupal::time()->getRequestTime();
      foreach ($user_ids as $uid) {
        $user = User::load($uid);
    
        // Query valid (non-expired) MembershipPayment entities for this user.
        $payment_ids = \Drupal::entityTypeManager()->getStorage('membership_payment')->getQuery()
          ->condition('status', 'succeeded')
          ->condition('paid_through', $now, '>=')
          ->condition('user_id', $uid)
          ->accessCheck(FALSE)
          ->execute();
    
        if (empty($payment_ids)) {
          $this->removeMembershipRole($uid);
        }
        else {
          $this->addMembershipRole($uid);
        }
      }
  }
  
  public function addMembershipRole($user_id) {
    $user = User::load($user_id);
    if (!$user->hasRole('member')) {
      $user->addRole('member');
      $user->save();
      \Drupal::logger('membership')->notice('Added member role from user @uid', ['@uid' => $user->id()]);
    }
  }

  public function removeMembershipRole($user_id) {
    $user = User::load($user_id);
    if ($user->hasRole('member')) {
      $user->removeRole('member');
      $user->save();
      \Drupal::logger('membership')->notice('Removed member role from user @uid', ['@uid' => $user->id()]);
    }
  }
}