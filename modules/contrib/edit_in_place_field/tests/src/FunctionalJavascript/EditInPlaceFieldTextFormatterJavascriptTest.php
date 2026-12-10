<?php

namespace Drupal\Tests\edit_in_place_field\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the string edit-in-place formatter through the browser UI.
 *
 * @group edit_in_place_field
 */
#[RunTestsInSeparateProcesses]
class EditInPlaceFieldTextFormatterJavascriptTest extends WebDriverTestBase {

  use ContentTypeCreationTrait;
  use NodeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'user',
    'edit_in_place_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createContentType([
      'type' => 'page',
      'name' => 'Page',
    ]);

    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => 'field_editable_text',
      'type' => 'string',
      'cardinality' => 1,
    ])->save();

    FieldConfig::create([
      'entity_type' => 'node',
      'bundle' => 'page',
      'field_name' => 'field_editable_text',
      'label' => 'Editable text',
    ])->save();

    $this->container->get('entity_display.repository')
      ->getViewDisplay('node', 'page')
      ->setComponent('field_editable_text', [
        'type' => 'edit_in_place_field_text',
        'label' => 'hidden',
      ])
      ->save();

  }

  /**
   * Tests a permitted user can update a string field through the rendered page.
   */
  public function testEditableStringFieldCanBeUpdatedInPlace(): void {
    $account = $this->drupalCreateUser([
      'access content',
      'edit any page content',
      'edit in place field editing permission',
    ]);
    $this->drupalLogin($account);

    $node = $this->createNode([
      'type' => 'page',
      'title' => 'Editable node',
      'field_editable_text' => 'Alpha',
    ]);

    $this->drupalGet($node->toUrl());

    $assert_session = $this->assertSession();
    $assert_session->pageTextContains('Alpha');
    $assert_session->elementExists('css', '.edit-in-place-clickable.edit-in-place-clickable-init');

    $this->getSession()->getPage()->find('css', '.edit-in-place-editable')->click();
    $field = $assert_session->waitForElementVisible('css', 'input[name="field_editable_text[]"]');
    $this->assertNotNull($field, 'The edit-in-place text field is visible after clicking the rendered value.');
    $field->setValue('Omega');

    $this->getSession()->getPage()->pressButton('Save');
    $assert_session->assertWaitOnAjaxRequest();
    $assert_session->waitForText('Omega');

    $assert_session->pageTextContains('Omega');
    $assert_session->pageTextNotContains('Alpha');
    $assert_session->elementExists('css', '.edit-in-place-clickable.edit-in-place-clickable-init');

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache([$node->id()]);
    /** @var \Drupal\node\NodeInterface $updated_node */
    $updated_node = Node::load($node->id());
    $this->assertSame('Omega', $updated_node->get('field_editable_text')->value);
  }

}
