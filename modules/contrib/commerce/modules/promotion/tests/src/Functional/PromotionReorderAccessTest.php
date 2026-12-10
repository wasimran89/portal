<?php

namespace Drupal\Tests\commerce_promotion\Functional;

use Drupal\Core\Form\FormState;
use Drupal\Tests\commerce\Functional\CommerceBrowserTestBase;
use Drupal\commerce_promotion\Entity\Promotion;

/**
 * Tests access to the promotion reorder form.
 *
 * @group commerce
 */
class PromotionReorderAccessTest extends CommerceBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_promotion',
  ];

  /**
   * Tests that users without update access cannot reorder promotions.
   */
  public function testReorderAccess() {
    $promotions = [];
    foreach (['First', 'Second'] as $weight => $name) {
      $promotions[$name] = $this->createEntity('commerce_promotion', [
        'name' => $name,
        'order_types' => ['default'],
        'stores' => [$this->store->id()],
        'offer' => [
          'target_plugin_id' => 'order_percentage_off',
          'target_plugin_configuration' => ['percentage' => '0.10'],
        ],
        'start_date' => '2017-01-01',
        'status' => TRUE,
        'weight' => $weight,
      ]);
    }
    $first_id = $promotions['First']->id();
    $second_id = $promotions['Second']->id();

    $view_only_user = $this->drupalCreateUser([
      'access commerce_promotion overview',
      'view commerce_promotion',
    ]);
    $this->drupalLogin($view_only_user);
    $this->drupalGet('/admin/commerce/promotions/reorder');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('First');
    $this->assertSession()->buttonNotExists('Save');
    $this->assertSession()->elementAttributeExists('css', "[name='promotions[$first_id][weight]']", 'disabled');

    // Disabled fields are not submitted by the browser, so call the submit
    // handler directly to ensure the weights are not saved.
    $list_builder = \Drupal::entityTypeManager()->getListBuilder('commerce_promotion');
    $form_state = new FormState();
    $this->container->get('current_user')->setAccount($view_only_user);
    $form = $list_builder->buildForm([], $form_state);
    $form_state->setValue('promotions', [
      $first_id => ['weight' => 5],
      $second_id => ['weight' => -5],
    ]);
    $list_builder->submitForm($form, $form_state);
    $this->assertEquals(0, Promotion::load($first_id)->getWeight());
    $this->assertEquals(1, Promotion::load($second_id)->getWeight());

    $editor = $this->drupalCreateUser([
      'access commerce_promotion overview',
      'update any commerce_promotion',
    ]);
    $this->drupalLogin($editor);
    $this->drupalGet('/admin/commerce/promotions/reorder');
    $this->submitForm([
      "promotions[$first_id][weight]" => 5,
      "promotions[$second_id][weight]" => -5,
    ], 'Save');
    $storage = \Drupal::entityTypeManager()->getStorage('commerce_promotion');
    $storage->resetCache();
    $this->assertEquals(5, $storage->load($first_id)->getWeight());
    $this->assertEquals(-5, $storage->load($second_id)->getWeight());
  }

}
