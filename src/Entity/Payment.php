<?php

namespace Drupal\membership\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\user\UserInterface;

/**
 * @ContentEntityType(
 *   id = "membership_payment",
 *   label = @Translation("Membership payment"),
 *   label_collection = @Translation("Membership payments"),
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\membership\PaymentListBuilder",
 *     "access" = "Drupal\Core\Entity\EntityAccessControlHandler",
 *     "views_data" = "Drupal\Core\Entity\Sql\SqlContentEntityViewsData",
 *     "form" = {
 *       "add" = "Drupal\membership\Form\PaymentForm",
 *       "edit" = "Drupal\membership\Form\PaymentForm",
 *       "delete" = "Drupal\membership\Form\PaymentDeleteForm"
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider"
 *     }
 *   },
 *   base_table = "membership_payment",
 *   admin_permission = "administer membership payments",
 *   translatable = FALSE,
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "label" = "label",
 *     "user_id" = "user_id"
 *   },
 *   links = {
 *     "canonical"   = "/admin/people/membership-payments/{membership_payment}",
 *     "add-form"    = "/admin/people/membership-payments/add",
 *     "edit-form"   = "/admin/people/membership-payments/{membership_payment}/edit",
 *     "delete-form" = "/admin/people/membership-payments/{membership_payment}/delete",
 *     "collection"  = "/admin/people/membership-payments"
 *   }
 * )
 */
class Payment extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    // ID and UUID.
    $fields['id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('ID'))
      ->setReadOnly(TRUE);
    $fields['uuid'] = BaseFieldDefinition::create('uuid')
      ->setLabel(t('UUID'))
      ->setReadOnly(TRUE);
    // A simple label for quick identification in the UI.
    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Label'))
      ->setDescription(t('SHORT description, e.g. "John Doe – 2025 renewal".'))
      ->setSettings(['max_length' => 255])
      ->setDefaultValue('')
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Payer user.
    $fields['user_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('User'))
      ->setDescription(t('The user who paid.'))
      ->setSetting('target_type', 'user')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['method'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Method'))
      ->setDescription(t('Method user paid with'))
      ->setRequired(TRUE)
      ->setSettings([
        'allowed_values' => [
          'stripe'   => 'Stripe Payment',
          'cash'      => 'Cash',
          'check'     => 'Check',
        ],
      ])
      ->setDefaultValue('stripe')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Status (Stripe-ish statuses).
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setDescription(t('Payment status.'))
      ->setRequired(TRUE)
      ->setSettings([
        'allowed_values' => [
          'pending'   => 'Pending',
          'succeeded' => 'Succeeded',
          'failed'    => 'Failed',
          'refunded'  => 'Refunded',
          'canceled'  => 'Canceled',
        ],
      ])
      ->setDefaultValue('pending')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 2])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Amount & currency.
    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Amount'))
      ->setSettings(['precision' => 10, 'scale' => 2])
      ->setRequired(TRUE)
      ->setDefaultValue('0.00')
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 3])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['currency'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Currency'))
      ->setSettings(['max_length' => 3])
      ->setDefaultValue('USD')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 4])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
      
    $fields['payment_timestamp'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Payment Date'))
      ->setDescription(t('When payment was completed'))
      ->setDisplayOptions('form', ['type' => 'datetime_timestamp', 'weight' => 5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
          
    $fields['paid_through'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Paid Through'))
      ->setDescription(t('When current membership ends'))
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => 6])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
      
    $fields['notes'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Notes'))
      ->setDescription(t('Additional notes field'))
      ->setSettings(['max_length' => 256])
      ->setDefaultValue('')
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 7])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Stripe identifiers.
    $fields['subscription_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Stripe subscription ID'))
      ->setSettings(['max_length' => 128])
      ->setDefaultValue('')
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
      
    $fields['payment_intent_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Stripe payment intent ID'))
      ->setSettings(['max_length' => 128])
      ->setDefaultValue('')
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 11])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Standard created/changed fields.
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setTranslatable(FALSE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setTranslatable(FALSE)
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }

  /**
   * Convenience: get the payer user.
   */
  public function getUser(): ?UserInterface {
    /** @var \Drupal\user\UserInterface|null $account */
    $account = $this->get('user_id')->entity;
    return $account ?: NULL;
  }

}
