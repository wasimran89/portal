<?php

namespace Drupal\Tests\edit_in_place_field\Unit;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\edit_in_place_field\Form\EditInPlaceFormBase;
use Drupal\edit_in_place_field\Form\EditInPlaceStringForm;
use Drupal\Tests\UnitTestCase;

/**
 * Tests edit-in-place access checks.
 *
 * @group edit_in_place_field
 */
class EditInPlaceFormBaseTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $current_user = $this->createMock(AccountProxyInterface::class);
    $current_user->method('getAccountName')->willReturn('test-user');

    $container = new ContainerBuilder();
    $container->set('current_user', $current_user);
    \Drupal::setContainer($container);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  /**
   * Tests entity and field access checks.
   */
  public function testLoadEntityAccess(): void {
    $cases = [
      [FALSE, TRUE, FALSE],
      [TRUE, FALSE, FALSE],
      [TRUE, TRUE, TRUE],
    ];

    foreach ($cases as [$entity_access, $field_access, $allowed]) {
      $field = $this->createMock(FieldItemListInterface::class);
      $field->method('access')->with('edit')->willReturn($field_access);

      $entity = $this->createMock(ContentEntityInterface::class);
      $entity->method('hasTranslation')->with('en')->willReturn(FALSE);
      $entity->method('hasField')->with('field_editable_text')->willReturn(TRUE);
      $entity->method('access')->with('update')->willReturn($entity_access);
      $entity->method('get')->with('field_editable_text')->willReturn($field);

      $storage = $this->createMock(EntityStorageInterface::class);
      $storage->method('load')->with('1')->willReturn($entity);

      $entity_type_manager = $this->createMock(EntityTypeManagerInterface::class);
      $entity_type_manager->method('getStorage')->with('entity_test')->willReturn($storage);

      $form = new TestAccessForm(
        $entity_type_manager,
        $this->createMock(ThemeManagerInterface::class),
      );
      $error_response = new AjaxResponse();
      $result = $form->loadTestEntity($this->data(), $error_response);

      $this->assertSame($allowed ? $entity : NULL, $result);
    }
  }

  /**
   * Returns valid target data.
   */
  protected function data(): array {
    return [
      EditInPlaceFormBase::VAR_FIELD_NAME => 'field_editable_text',
      EditInPlaceFormBase::VAR_ENTITY_TYPE => 'entity_test',
      EditInPlaceFormBase::VAR_ENTITY_ID => '1',
      EditInPlaceFormBase::VAR_ENTITY_LANG_CODE => 'en',
    ];
  }

}

/**
 * Test form.
 */
class TestAccessForm extends EditInPlaceStringForm {

  public function loadTestEntity(array $data, AjaxResponse &$error_response): ?FieldableEntityInterface {
    return $this->loadEntity($data, $error_response);
  }

  protected function getResponse($error_type = NULL, $data = []): AjaxResponse {
    return new AjaxResponse();
  }

}
