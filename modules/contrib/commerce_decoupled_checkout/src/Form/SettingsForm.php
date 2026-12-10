<?php

namespace Drupal\commerce_decoupled_checkout\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures additional order fields accepted by the order create resource.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    // Let ConfigFormBase construct itself with the services required by the
    // installed Drupal version, then add the service specific to this form.
    $instance = parent::create($container);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'commerce_decoupled_checkout_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['commerce_decoupled_checkout.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('commerce_decoupled_checkout.settings');

    $form['allowed_order_fields'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Additional allowed order fields'),
      '#description' => $this->t('The type, email, store, and order items fields are allowed by default. Use the options above to allow additional fields to be set through decoupled checkout.'),
      '#options' => $this->getOrderFieldOptions(),
      '#default_value' => $config->get('allowed_order_fields') ?: [],
      '#empty_value' => [],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // Checkbox elements retain unselected options as zero values, so remove
    // them before storing the exact field machine names in configuration.
    $allowed_order_fields = array_values(array_filter($form_state->getValue('allowed_order_fields')));

    $this->config('commerce_decoupled_checkout.settings')
      ->set('allowed_order_fields', $allowed_order_fields)
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * Builds options from configurable fields attached to order bundles.
   *
   * Base properties are deliberately excluded because the endpoint must not
   * allow clients to opt into security-sensitive Commerce order properties.
   *
   * @return array
   *   Field labels keyed by field machine name.
   */
  protected function getOrderFieldOptions() {
    $field_configs = $this->entityTypeManager
      ->getStorage('field_config')
      ->loadByProperties(['entity_type' => 'commerce_order']);
    $options = [];

    foreach ($field_configs as $field_config) {
      $field_name = $field_config->getName();
      $options[$field_name] = $this->t('@label (@name)', [
        '@label' => $field_config->label(),
        '@name' => $field_name,
      ]);
    }

    ksort($options);
    return $options;
  }

}
