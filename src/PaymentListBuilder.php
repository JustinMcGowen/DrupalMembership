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
    $header['user'] = $this->t('User');
    $header['method'] = $this->t('Method');
    $header['status'] = $this->t('Status');
    $header['amount'] = $this->t('Amount');
    $header['payment_timestamp'] = $this->t('Paid On');
    $header['paid_through'] = $this->t('Paid Through');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\membership\Entity\Payment $entity */
    
    $short_date = \Drupal::entityTypeManager()
      ->getStorage('date_format')
      ->load('short_date');
    
    $date_format = $short_date ? 'short_date' : 'short';
    
    
    $row['id'] = $entity->id();

    $account = $entity->get('user_id')->entity;
    $row['user'] = $account ? $account->toLink() : $this->t('Anonymous');

    $row['method'] = $entity->get('method')->value ?: '-';
    $row['status'] = $entity->get('status')->value ?: '-';
    $row['amount'] = $entity->get('amount')->value ?: '0.00';

    $row['payment_timestamp'] = \Drupal::service('date.formatter')->format($entity->get('payment_timestamp')->value, 'short');
    $row['paid_through'] = \Drupal::service('date.formatter')->format($entity->get('paid_through')->date->getTimestamp(), $date_format);

    return $row + parent::buildRow($entity);
  }

}
