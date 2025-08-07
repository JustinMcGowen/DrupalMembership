<?php

namespace Drupal\membership\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

// TODO: make form safe by adding fields and role links instead of plain text
class MembershipSettingsForm extends ConfigFormBase {

  public function getFormId() {
    return 'membership_settings_form';
  }

  protected function getEditableConfigNames() {
    return ['membership.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('membership.settings');

    $form['price_role_map'] = [
      '#type' => 'textarea',S
      '#title' => $this->t('Price ID to Role Mapping (CLEAR CACHE AFTER UPDATING)'),
      '#default_value' => $config->get('price_role_map') ?? '',
      '#description' => $this->t('Enter one mapping per line in the format: <code>price_abc123|authenticated</code>'),
    ];

    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('membership.settings')
      ->set('price_role_map', $form_state->getValue('price_role_map'))
      ->save();

    parent::submitForm($form, $form_state);
  }
}