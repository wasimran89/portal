<?php

namespace Drupal\Tests\commerce_agree_terms\Unit;

use Drupal\commerce_agree_terms\Plugin\Commerce\CheckoutPane\AgreeTerms;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutFlow\CheckoutFlowInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormState;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\Core\Entity\EntityStorageInterface;

/**
 * Tests agree term pane.
 *
 * @group commerce_agree_terms
 */
class AgreeTermsTest extends UnitTestCase {

  /**
   * Entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Checkout flow.
   */
  protected CheckoutFlowInterface $checkoutFlow;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $this->entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $nodeStorage = $this->createMock(EntityStorageInterface::class);
    $node = $this->createMock(Node::class);

    $node->method('getTitle')->willReturn('Test Node');
    $nodeStorage->method('load')->willReturn($node);
    $this->entityTypeManager->method('getStorage')->willReturn($nodeStorage);

    $this->checkoutFlow = $this->createMock(CheckoutFlowInterface::class);
    $this->checkoutFlow->method('getSteps')->willReturn([]);
  }

  /**
   * Test building summary.
   */
  public function testBuildConfigurationSummary() {
    $pane = new AgreeTerms($this->getDefaultPluginConfiguration(), 'test_plugin', $this->getPluginDefinition(), $this->checkoutFlow, $this->entityTypeManager);
    $summary = $pane->buildConfigurationSummary();

    $this->assertEquals('Prefix text: Prefix text<br>Description: Some description with an external link <a href="https://www.example.com">Agreement</a><br>Link text: Link text<br>Error text: Invalid text<br>Window opens in: New window<br>Terms page: Test Node<br>', $summary);
  }

  /**
   * Test build configuration form.
   */
  public function testBuildConfigurationForm() {
    $configuration = $this->getDefaultPluginConfiguration();

    $pane = new AgreeTerms($configuration, 'test_plugin', $this->getPluginDefinition(), $this->checkoutFlow, $this->entityTypeManager);
    $form = $pane->buildConfigurationForm([], new FormState());

    $assert_keys = [
      'prefix_text',
      'description',
      'link_text',
      'invalid_text',
      'new_window',
    ];

    foreach ($assert_keys as $key) {
      $this->assertArrayHasKey($key, $form);
      $this->assertSame($configuration[$key], $form[$key]['#default_value']);
    }

    $this->assertArrayHasKey('nid', $form);
    $this->assertInstanceOf(NodeInterface::class, $form['nid']['#default_value']);
  }

  /**
   * Test submit configuration.
   */
  public function testSubmitConfigurationForm() {
    $pane = new AgreeTerms([], 'test_plugin', $this->getPluginDefinition(), $this->checkoutFlow, $this->entityTypeManager);
    $configuration = $this->getDefaultPluginConfiguration();

    $formState = $this->createMock(FormState::class);
    $formState->expects($this->atLeast(1))->method('getErrors')->willReturn([]);
    $formState->expects($this->atLeast(1))->method('getValue')->willReturn($configuration);

    $form = ['#parents' => []];

    $pane->submitConfigurationForm($form, $formState);
    $saved_configuration = $pane->getConfiguration();

    $assert_keys = [
      'nid',
      'link_text',
      'description',
      'prefix_text',
      'invalid_text',
      'new_window',
    ];

    foreach ($assert_keys as $key) {
      $this->assertSame($configuration[$key], $saved_configuration[$key]);
    }
  }

  /**
   * Test form validation.
   */
  public function testValidatePaneForm() {
    $pane = new AgreeTerms([], 'test_plugin', $this->getPluginDefinition(), $this->checkoutFlow, $this->entityTypeManager);

    $pane_form = [
      '#parents' => [],
    ];
    $complete_form = [];

    $formState = $this->createMock(FormState::class);
    $formState->expects($this->once())->method('getValue')->willReturn([
      'terms_and_conditions' => FALSE,
    ]);
    $formState->expects($this->once())->method('setError');

    $pane->validatePaneForm($pane_form, $formState, $complete_form);
  }

  /**
   * Default configuration for testing.
   */
  protected function getDefaultPluginConfiguration(): array {
    return [
      'prefix_text' => 'Prefix text',
      'link_text' => 'Link text',
      'invalid_text' => 'Invalid text',
      'description' => 'Some description with an external link <a href="https://www.example.com">Agreement</a>',
      'new_window' => 1,
      'nid' => 1,
      'display_label' => 1,
    ];
  }

  /**
   * Plugin definition.
   */
  protected function getPluginDefinition(): array {
    return [
      'default_step' => 'test_step',
      'wrapper_element' => 'div',
    ];
  }

}
