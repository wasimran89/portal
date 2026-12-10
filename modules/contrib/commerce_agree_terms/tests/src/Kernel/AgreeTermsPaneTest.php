<?php

namespace Drupal\Tests\commerce_agree_terms\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;
use Drupal\Tests\node\Traits\NodeCreationTrait;

/**
 * Tests agree term pane.
 *
 * @group commerce_agree_terms
 */
class AgreeTermsPaneTest extends OrderKernelTestBase {

  use NodeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_checkout',
    'commerce_agree_terms',
    'node',
  ];

  /**
   * The checkout pane manager.
   *
   * @var \Drupal\commerce_checkout\CheckoutPaneManager
   */
  protected $paneManager;

  /**
   * The checkout flow.
   *
   * @var \Drupal\Core\Entity\EntityInterface|null
   */
  protected $checkoutFlow;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['commerce_checkout']);
    $this->paneManager = $this->container->get('plugin.manager.commerce_checkout_pane');
    $this->checkoutFlow = $this->container->get('entity_type.manager')
      ->getStorage('commerce_checkout_flow')
      ->load('default');
  }

  /**
   * Test building pane and label generation.
   *
   * @dataProvider paneConfigurationsProvider
   */
  public function testAgreeTermsPane(array $configuration, string $expected_title) {
    $node = $this->createNode(['type' => 'article']);

    $default_configuration = [
      'nid' => $node->id(),
    ];

    $configuration = array_merge($default_configuration, $configuration);
    $pane = $this->paneManager->createInstance('agree_terms', $configuration, $this->checkoutFlow->getPlugin());

    $formState = new FormState();
    $pane_form = [];
    $complete_form = [];

    $pane_form = $pane->buildPaneForm($pane_form, $formState, $complete_form);

    $this->assertArrayHasKey('terms_and_conditions', $pane_form);
    $this->assertSame($expected_title, $pane_form['terms_and_conditions']['#title']);

    if (!empty($configuration['description'])) {
      $this->assertArrayHasKey('#description', $pane_form['terms_and_conditions']);
      $this->assertSame($configuration['description'], $pane_form['terms_and_conditions']['#description']);
    }
  }

  /**
   * Tests case when a node for terms wasn't added.
   */
  public function testAgreeTermsPaneWithoutTermsNode() {
    $pane = $this->paneManager->createInstance('agree_terms', [], $this->checkoutFlow->getPlugin());

    $formState = new FormState();
    $pane_form = [];
    $complete_form = [];

    $pane_form = $pane->buildPaneForm($pane_form, $formState, $complete_form);

    $this->assertArrayNotHasKey('terms_and_conditions', $pane_form);
  }

  /**
   * Provide test cases for the pane.
   */
  public static function paneConfigurationsProvider(): array {
    return [
      [
        'configuration' => [],
        'expected_title' => 'I agree with the <a href="/node/1" target="_blank">Terms and Conditions</a>',
      ],
      [
        'configuration' => [
          'link_text' => 'Test Link Text',
          'prefix_text' => 'Test Prefix Text %terms',
          'description' => 'Some test description',
        ],
        'expected_title' => 'Test Prefix Text <a href="/node/1" target="_blank">Test Link Text</a>',
      ],
      [
        'configuration' => [
          'link_text' => 'Test Link Text',
        ],
        'expected_title' => 'I agree with the <a href="/node/1" target="_blank">Test Link Text</a>',
      ],
      [
        'configuration' => [
          'prefix_text' => 'Test Prefix Text %terms',
        ],
        'expected_title' => 'Test Prefix Text <a href="/node/1" target="_blank">Terms and Conditions</a>',
      ],
    ];
  }

}
