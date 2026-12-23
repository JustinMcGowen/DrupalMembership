<?php

namespace Drupal\membership\Service;

use Drupal\user\Entity\User;
use Drupal\membership\Entity\MembershipPayment;
use Drupal\Core\Datetime\DrupalDateTime;
use Stripe\Stripe;

class RoleSyncService {

  // Takes one member (or null to check all members) and verifies if they have an active membership 
  // if so, they will be added to the member role 
  // if not, they will be removed from it 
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
  
      $config = \Drupal::config('membership.settings');
      $stripe_config = \Drupal::config('stripe.settings');
      $environment = $stripe_config->get('environment');
      $apiKey = $stripe_config->get('apikey.' . $environment . '.secret');
      Stripe::setApiKey($apiKey);
      
          
      $parser = \Drupal::service('membership.price_role_mapping_parser');
      $price_map = $parser->parse($config->get('price_role_map'));
    
      $payments_manager = \Drupal::entityTypeManager()->getStorage('membership_payment');
      $now = DrupalDateTime::createFromTimestamp( \Drupal::time()->getRequestTime() );
      foreach ($user_ids as $uid) {
        $user = User::load($uid);
            
        // Query valid (non-expired) MembershipPayment entities for this user.
        $payment_ids = $payments_manager->getQuery()
          ->condition('status', 'succeeded')
          ->condition('paid_through', $now, '>=')
          ->condition('user_id', $uid)
          ->accessCheck(FALSE)
          ->execute();
        $payments = $payments_manager->loadMultiple($payment_ids);
    
        $roles_to_add = [];
        $roles_to_remove = [];
        foreach($price_map as $sub => $roles){
          foreach($roles as $role){
            if(!in_array($role, $roles_to_remove)){
              $roles_to_remove[] = $role;
            }
          }
        }
    
        // for every payment the user has, add the role of the payment to roles to add
        foreach($payments as $payment){
          if($payment->get('subscription_id')->value){
              $subscription = \Stripe\Subscription::retrieve($payment->get('subscription_id')->value);
              $price_id = $subscription->items->data[0]->price->id;
              if (isset($price_map[$price_id])) {
                foreach($price_map[$price_id] as $role){
                  if(!in_array($role, $roles_to_add)){
                    $roles_to_add[] = $role;
                  }
                  if(in_array($role, $roles_to_remove)){
                    $key = array_search($role, $roles_to_remove);
                    unset($roles_to_remove[$key]);
                  }
                }
              }
          }else{ //override for cash payments and such (BIC)
              if(!in_array('member', $roles_to_add)){
                $roles_to_add[] = 'member';
              }
              if(in_array('member', $roles_to_remove)){
                $key = array_search('member', $roles_to_remove);
                unset($roles_to_remove[$key]);
              }
          }
        }
        
        $this->removeMembershipRole($uid, $roles_to_remove);
        
        $this->addMembershipRole($uid, $roles_to_add);
        if (empty($payment_ids)) {
          $this->removeMembershipNewsletter($uid);
        }
        else {
          $this->addMembershipNewsletter($uid);
        }

        try {
          \Drupal::service('membership.mailer')->notify($uid);
        }
        catch (\Exception $e) {
          \Drupal::logger('membership')->error('Membership email failed for user @uid: @message', ['@uid' => $uid, '@message' => $e->getMessage()]);
        }
      }
  }
  
  public function addMembershipRole($user_id, $roles = ['member']) {
    $user = User::load($user_id);
    foreach($roles as $role){
      if (!$user->hasRole($role)) {
        $user->addRole($role);
        $user->save();
        \Drupal::logger('membership')->notice('Added @role role from user @uid', ['@role' => $role, '@uid' => $user->id()]);
      }  
    }
  }

  public function removeMembershipRole($user_id, $roles = ['member']) {
    $user = User::load($user_id);
    foreach($roles as $role){
      if ($user->hasRole($role)) {
        $user->removeRole($role);
        $user->save();
        \Drupal::logger('membership')->notice('Removed @role role from user @uid', ['@role' => $role, '@uid' => $user->id()]);
      }
    }
  }
  
  // 'default' is our generic newsletter -> adding to 'members' newsletter will auto remove them
  public function addMembershipNewsletter($user_id) {
    $user = User::load($user_id);
    $subscription_manager = \Drupal::service('simplenews.subscription_manager');
    $subscription_manager->subscribe($user->getEmail(), 'members');
    $subscription_manager->unsubscribe($user->getEmail(), 'default');
  }
  
  public function removeMembershipNewsletter($user_id) {
    $user = User::load($user_id);
    $subscription_manager = \Drupal::service('simplenews.subscription_manager');
    $subscription_manager->unsubscribe($user->getEmail(), 'members');
    $subscription_manager->subscribe($user->getEmail(), 'default');
  }
}