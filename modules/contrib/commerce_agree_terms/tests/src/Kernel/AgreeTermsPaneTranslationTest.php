<?php

namespace Drupal\Tests\commerce_agree_terms\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;

/**
 * Test pane translation functional.
 *
 * @group commerce_agree_terms
 */
class AgreeTermsPaneTranslationTest extends OrderKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_checkout',
    'commerce_agree_terms',
    'commerce_agree_terms_test',
    'config_translation',
    'language',
    'locale',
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
   * Language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['language']);
    $this->installConfig(['commerce_checkout']);
    $this->installConfig(['commerce_agree_terms_test']);
    $this->installSchema('locale', [
      'locales_location',
      'locales_source',
      'locales_target',
    ]);

    ConfigurableLanguage::createFromLangcode('de')->save();

    $this->paneManager = $this->container->get('plugin.manager.commerce_checkout_pane');
    $this->languageManager = $this->container->get('language_manager');
  }

  /**
   * Tested that pane correctly uses translated configuration.
   */
  public function testConfigurationTranslation() {
    $language = $this->languageManager->getLanguage('de');
    $this->languageManager->setConfigOverrideLanguage($language);

    $this->checkoutFlow = $this->container->get('entity_type.manager')
      ->getStorage('commerce_checkout_flow')
      ->load('default');

    $visible_panes = $this->checkoutFlow->getPlugin()->getVisiblePanes('review');
    $pane_form = [];
    $complete_form = [];

    $pane_form = $visible_panes['agree_terms']->buildPaneForm($pane_form, new FormState(), $complete_form);
    $paneConfiguration = $visible_panes['agree_terms']->getConfiguration();

    $this->assertSame('Ich stimme den Bedingungen zu.', $pane_form['terms_and_conditions']['#title']);

    $this->assertSame('Geschäftsbedingungen', $paneConfiguration['link_text']);
    $this->assertSame('Ich stimme den Bedingungen zu.', $paneConfiguration['prefix_text']);
    $this->assertSame('Sie müssen den Nutzungsbedingungen zustimmen, bevor Sie fortfahren können.', $paneConfiguration['invalid_text']);
  }

}
