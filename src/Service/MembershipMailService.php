<?php

namespace Drupal\membership\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\membership\Entity\Payment;
use Drupal\user\UserDataInterface;
use Drupal\user\UserInterface;
use Stripe\Invoice;

class MembershipMailService {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected UserDataInterface $userData,
    protected StateInterface $state,
    protected LockBackendInterface $lock,
    protected MailManagerInterface $mailManager,
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
    protected LoggerChannelFactoryInterface $loggerFactory,
    protected StripeSetupService $stripeSetup,
  ) {}

  public function notify($uid): void {
    $lock_name = 'membership_mail:' . $uid;
    if (!$this->lock->acquire($lock_name)) {
      return;
    }
    try {
      $this->sendUnsent((int) $uid);
    }
    finally {
      $this->lock->release($lock_name);
    }
  }

  protected function sendUnsent(int $uid): void {
    $account = $this->entityTypeManager->getStorage('user')->load($uid);
    if (!$account instanceof UserInterface || !$account->getEmail()) {
      return;
    }

    // Set on the first run, so payments from before the deploy send nothing.
    $since = $this->state->get('membership.emails_since');
    if ($since === NULL) {
      $since = $this->time->getRequestTime();
      $this->state->set('membership.emails_since', $since);
    }

    $today = $this->ymd($this->time->getRequestTime());
    $current = $this->currentPayment($uid, $today);
    $previous = $this->previousSuccess($uid, $current);
    $resolved = $this->resolve($current, $previous, $today);
    if (!$resolved) {
      return;
    }
    [$key, $payment] = $resolved;

    $is_new = $key === 'cash_lapse'
      ? $payment->get('paid_through')->value >= $this->ymd($since)
      : (int) $payment->get('created')->value >= $since;
    $sent = $this->userData->get('membership', $uid, 'mail_sent') ?: [];
    $sent_key = $key . ':' . $payment->id();
    if (!$is_new || in_array($sent_key, $sent, TRUE)) {
      return;
    }

    $site_name = $this->configFactory->get('system.site')->get('name');
    $params = ['name' => $account->getDisplayName()] + match ($key) {
      'welcome' => [
        'site_name' => $site_name,
        'paid_through' => $this->formatDate($payment->get('paid_through')->value),
        'recurring' => $this->isStripe($payment),
      ],
      'stripe_renew' => [
        'amount' => $this->formatAmount($payment),
      ],
      'stripe_fail' => [
        'site_name' => $site_name,
        'amount' => $this->formatAmount($payment),
        'paid_through' => $this->formatDate($previous->get('paid_through')->value),
        'invoice_url' => $this->invoiceUrl($payment),
      ],
      'cash_lapse' => [],
    };

    $result = $this->mailManager->mail('membership', $key, $account->getEmail(), $account->getPreferredLangcode(), $params);
    if (!empty($result['result'])) {
      $sent[] = $sent_key;
      $this->userData->set('membership', $uid, 'mail_sent', $sent);
      $this->loggerFactory->get('membership')->notice('Sent @key email to user @uid for payment @pid.', [
        '@key' => $key,
        '@uid' => $uid,
        '@pid' => $payment->id(),
      ]);
    }
  }

  /**
   * Returns [mail key, payment the mail is for] or NULL.
   *
   * $current: latest payment of any status paid through today or later.
   * $previous: latest successful payment other than $current.
   */
  protected function resolve(?Payment $current, ?Payment $previous, string $today): ?array {
    if ($current && $current->get('status')->value === 'succeeded') {
      if (!$previous) {
        return ['welcome', $current];
      }
      return $this->isStripe($current) ? ['stripe_renew', $current] : NULL;
    }
    if (!$previous || $previous->get('paid_through')->value >= $today) {
      return NULL;
    }
    if (!$this->isStripe($previous)) {
      return ['cash_lapse', $previous];
    }
    if ($current && $current->get('status')->value === 'failed') {
      return ['stripe_fail', $current];
    }
    return NULL;
  }

  protected function currentPayment(int $uid, string $today): ?Payment {
    return $this->first($this->paymentQuery($uid)->condition('paid_through', $today, '>='));
  }

  protected function previousSuccess(int $uid, ?Payment $current): ?Payment {
    $query = $this->paymentQuery($uid)->condition('status', 'succeeded');
    if ($current) {
      $query->condition('id', $current->id(), '<>');
    }
    return $this->first($query);
  }

  protected function paymentQuery(int $uid): QueryInterface {
    return $this->entityTypeManager->getStorage('membership_payment')->getQuery()
      ->condition('user_id', $uid)
      ->sort('payment_timestamp', 'DESC')
      ->sort('id', 'DESC')
      ->range(0, 1)
      ->accessCheck(FALSE);
  }

  protected function first(QueryInterface $query): ?Payment {
    $ids = $query->execute();
    return $ids ? $this->entityTypeManager->getStorage('membership_payment')->load(reset($ids)) : NULL;
  }

  protected function isStripe(Payment $payment): bool {
    return !empty($payment->get('subscription_id')->value);
  }

  protected function ymd(int $timestamp): string {
    return DrupalDateTime::createFromTimestamp($timestamp)->format('Y-m-d');
  }

  protected function formatDate(?string $date): ?string {
    return $date ? (new DrupalDateTime($date))->format('F j, Y') : NULL;
  }

  protected function formatAmount(Payment $payment): string {
    $amount = number_format((float) $payment->get('amount')->value, 2);
    $currency = strtoupper((string) $payment->get('currency')->value);
    return in_array($currency, ['', 'USD'], TRUE) ? '$' . $amount : $amount . ' ' . $currency;
  }

  protected function invoiceUrl(Payment $payment): ?string {
    $invoice_id = $payment->get('invoice_id')->value;
    if (!$invoice_id) {
      return NULL;
    }
    try {
      $this->stripeSetup->init();
      return Invoice::retrieve($invoice_id)->hosted_invoice_url ?: NULL;
    }
    catch (\Exception $e) {
      $this->loggerFactory->get('membership')->warning('Could not get invoice URL for @invoice: @message', [
        '@invoice' => $invoice_id,
        '@message' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

}
