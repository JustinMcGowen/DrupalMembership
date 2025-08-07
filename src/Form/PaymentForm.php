<?php

namespace Drupal\membership\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

class PaymentForm extends ContentEntityForm {
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildForm($form, $form_state);
    return $form;
  }

  public function save(array $form, FormStateInterface $form_state) {
    $entity = $this->getEntity();
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Payment @id saved.', ['@id' => $entity->id()]));
    $form_state->setRedirect('entity.membership_payment.canonical', ['membership_payment' => $entity->id()]);
    return $status;
  }
}