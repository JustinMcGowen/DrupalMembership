<?php

namespace Drupal\membership;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Link;
use Drupal\Core\Url;

class PaymentListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['id'] = $this->t('ID');
    $header['label'] = $this->t('Label');
    $header['user'] = $this->t('User');
    $header['status'] = $this->t('Status');
    $header['amount'] = $this->t('Amount');
    $header['currency'] = $this->t('Currency');
    $header['period'] = $this->t('Period');
    $header['created'] = $this->t('Created');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\membership\Entity\Payment $entity */
    $row['id'] = $entity->id();
    $row['label'] = Link::fromTextAndUrl(
      $entity->label() ?: $this->t('(no label)'),
      Url::fromRoute('entity.membership_payment.canonical', ['membership_payment' => $entity->id()])
    );

    $account = $entity->get('uid')->entity;
    $row['user'] = $account ? $account->toLink() : $this->t('Anonymous');

    $row['status'] = $entity->get('status')->value ?: '-';
    $row['amount'] = $entity->get('amount')->value ?: '0.00';
    $row['currency'] = $entity->get('currency')->value ?: 'USD';

    $start = $entity->get('starts_at')->value ? \Drupal::service('date.formatter')->format($entity->get('starts_at')->value, 'short') : '-';
    $end   = $entity->get('ends_at')->value   ? \Drupal::service('date.formatter')->format($entity->get('ends_at')->value, 'short')   : '-';
    $row['period'] = $start . ' → ' . $end;

    $row['created'] = \Drupal::service('date.formatter')->format($entity->get('created')->value, 'short');

    return $row + parent::buildRow($entity);
  }

}
