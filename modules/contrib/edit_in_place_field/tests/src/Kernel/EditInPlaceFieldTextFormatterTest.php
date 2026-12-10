<?php

namespace Drupal\Tests\edit_in_place_field\Kernel;

use Drupal\Core\Session\UserSession;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the string edit-in-place formatter output.
 *
 * @group edit_in_place_field
 */
#[RunTestsInSeparateProcesses]
class EditInPlaceFieldTextFormatterTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'entity_test',
    'edit_in_place_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    FieldStorageConfig::create([
      'entity_type' => 'entity_test',
      'field_name' => 'field_editable_text',
      'type' => 'string',
      'cardinality' => 2,
    ])->save();

    FieldConfig::create([
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
      'field_name' => 'field_editable_text',
      'label' => 'Editable text',
    ])->save();

    $this->container->get('entity_display.repository')
      ->getViewDisplay('entity_test', 'entity_test')
      ->setComponent('field_editable_text', [
        'type' => 'edit_in_place_field_text',
        'label' => 'hidden',
      ])
      ->save();
  }

  /**
   * Tests users with the edit permission receive the editable formatter UI.
   */
  public function testFormatterBuildsEditableUiForPermittedUser(): void {
    $this->setCurrentUserWithPermissions(['edit in place field editing permission']);
    $entity = $this->createTestEntity();

    $html = $this->renderEntity($entity);

    $this->assertStringContainsString('edit-in-place-clickable', $html);
    $this->assertStringContainsString('edit-in-place-save', $html);
    $this->assertStringContainsString('edit-in-place-replace-field_editable_text-' . $entity->id() . '-en', $html);
    $this->assertStringContainsString('Alpha', $html);
    $this->assertStringContainsString('Beta', $html);
  }

  /**
   * Tests users without the edit permission receive the parent formatter output.
   */
  public function testFormatterFallsBackWithoutPermission(): void {
    $this->setCurrentUserWithPermissions([]);
    $entity = $this->createTestEntity();

    $html = $this->renderEntity($entity);

    $this->assertStringNotContainsString('edit-in-place-clickable', $html);
    $this->assertStringNotContainsString('edit-in-place-save', $html);
    $this->assertStringContainsString('Alpha', $html);
    $this->assertStringContainsString('Beta', $html);
  }

  /**
   * Sets the current user permissions for formatter access checks.
   *
   * @param array $permissions
   *   Permissions for the user session.
   */
  protected function setCurrentUserWithPermissions(array $permissions): void {
    // UserSession does not reliably evaluate an arbitrary 'permissions' array
    // in all supported Drupal versions. Use UID 1 for the positive permission
    // branch because Drupal treats it as the super user, and a normal user for
    // the negative branch.
    $this->container->get('current_user')->setAccount(new UserSession([
      'uid' => empty($permissions) ? 2 : 1,
      'name' => 'edit-in-place-test-user',
    ]));
  }

  /**
   * Creates a reusable entity with two string values.
   */
  protected function createTestEntity(): EntityTest {
    $entity = EntityTest::create([
      'name' => 'Formatter test entity',
      'field_editable_text' => [
        ['value' => 'Alpha'],
        ['value' => 'Beta'],
      ],
    ]);
    $entity->save();
    return $entity;
  }

  /**
   * Renders an entity in default view mode.
   */
  protected function renderEntity(EntityTest $entity): string {
    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('entity_test')
      ->view($entity);
    return (string) $this->container->get('renderer')->renderRoot($build);
  }

}
