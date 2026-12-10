<?php

namespace Drupal\Tests\edit_in_place_field\Kernel;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\UserSession;
use Drupal\edit_in_place_field\Form\EditInPlaceFormBase;
use Drupal\edit_in_place_field\Form\EditInPlaceStringForm;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests saving string values through the edit-in-place form handler.
 *
 * @group edit_in_place_field
 */
#[RunTestsInSeparateProcesses]
class EditInPlaceStringFormTest extends EntityKernelTestBase {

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

    $this->container->get('current_user')->setAccount(new UserSession([
      'uid' => 2,
      'name' => 'edit-in-place-test-user',
      'permissions' => ['edit in place field editing permission'],
    ]));
  }

  /**
   * Tests that the actions wrapper is stable across Drupal 10.3, 11, and 12.
   */
  public function testBuildActionsUsesContainerWrapper(): void {
    /** @var \Drupal\edit_in_place_field\Form\EditInPlaceStringForm $form */
    $form = EditInPlaceStringForm::create($this->container);

    $build = $form->buildForm([], new FormState(), [
      'values' => [
        ['value' => 'Alpha'],
        ['value' => 'Beta'],
      ],
      'cardinality' => 2,
      EditInPlaceFormBase::VAR_FIELD_NAME => 'field_editable_text',
      EditInPlaceFormBase::VAR_ENTITY_TYPE => 'entity_test',
      EditInPlaceFormBase::VAR_ENTITY_ID => '1',
      EditInPlaceFormBase::VAR_AJAX_REPLACE_ID => 'edit-in-place-replace-field_editable_text-1-en',
    ]);

    $this->assertSame('container', $build['actions']['#type']);
    $this->assertSame('button', $build['actions']['save']['#type']);
    $this->assertSame('Save', (string) $build['actions']['save']['#value']);
    $this->assertSame(['edit-in-place-save'], $build['actions']['save']['#attributes']['class']);
    $this->assertSame([$form, 'inPlaceAction'], $build['actions']['save']['#ajax']['callback']);
    $this->assertSame('click', $build['actions']['save']['#ajax']['event']);

    $this->assertSame('button', $build['actions']['cancel']['#type']);
    $this->assertSame('Cancel', (string) $build['actions']['cancel']['#value']);
    $this->assertSame(['edit-in-place-cancel'], $build['actions']['cancel']['#attributes']['class']);
    $this->assertSame(['EditInPlaceFormBase::cancelCallback'], $build['actions']['cancel']['#submit']);
    $this->assertArrayNotHasKey('#submit', $build['actions']['cancel']['#attributes']);
  }

  /**
   * Tests the form response saves non-empty submitted values and rebinding AJAX.
   */
  public function testProcessResponseSavesStringValues(): void {
    $entity = EntityTest::create([
      'name' => 'Form test entity',
      'field_editable_text' => [
        ['value' => 'Alpha'],
        ['value' => 'Beta'],
      ],
    ]);
    $entity->save();

    /** @var \Drupal\edit_in_place_field\Form\EditInPlaceStringForm $form */
    $form = TestEditInPlaceStringForm::create($this->container);
    $ajax_replace = 'edit-in-place-replace-field_editable_text-' . $entity->id() . '-en';
    $response = $this->invokeProcessResponse($form, [
      EditInPlaceFormBase::VAR_FIELD_VALUES => ['Gamma', ''],
      EditInPlaceFormBase::VAR_FIELD_NAME => 'field_editable_text',
      EditInPlaceFormBase::VAR_ENTITY_TYPE => 'entity_test',
      EditInPlaceFormBase::VAR_ENTITY_ID => $entity->id(),
      EditInPlaceFormBase::VAR_AJAX_REPLACE_ID => $ajax_replace,
      EditInPlaceFormBase::VAR_ENTITY_LANG_CODE => 'en',
      EditInPlaceFormBase::VAR_LABEL_SUBSTITUTION => '',
    ]);

    $this->assertInstanceOf(AjaxResponse::class, $response);

    $storage = $this->container->get('entity_type.manager')->getStorage('entity_test');
    $storage->resetCache([$entity->id()]);
    $updated = $storage->load($entity->id());
    $this->assertSame(['Gamma'], array_column($updated->get('field_editable_text')->getValue(), 'value'));

    $commands = $response->getCommands();
    $this->assertNotEmpty($commands);

    // StatusMessageCommand also extends InsertCommand, so select the content
    // replacement command by its target selector instead of assuming there is
    // only one insert command in the response.
    $replace_selector = '.' . $ajax_replace . ' .edit-in-place-editable';
    $insert_commands = array_values(array_filter($commands, static fn (array $command): bool => ($command['command'] ?? NULL) === 'insert' && ($command['selector'] ?? NULL) === $replace_selector));
    $this->assertCount(1, $insert_commands);
    $this->assertSame($replace_selector, $insert_commands[0]['selector']);
    $this->assertStringContainsString('Gamma', (string) $insert_commands[0]['data']);
    $this->assertStringNotContainsString('Beta', (string) $insert_commands[0]['data']);

    $rebind_commands = array_values(array_filter($commands, static fn (array $command): bool => $command['command'] === 'rebindJS'));
    $this->assertCount(1, $rebind_commands);
    $this->assertSame('.' . $ajax_replace, $rebind_commands[0]['containerJquerySelector']);
  }

  /**
   * Tests that request data cannot change the target.
   */
  public function testProcessRequestUsesFormTarget(): void {
    $cases = [
      [
        'form_data' => [
          EditInPlaceFormBase::VAR_FIELD_NAME => 'field_editable_text',
          EditInPlaceFormBase::VAR_ENTITY_TYPE => 'entity_test',
          EditInPlaceFormBase::VAR_ENTITY_ID => '1',
          EditInPlaceFormBase::VAR_AJAX_REPLACE_ID => 'edit-in-place-replace-field_editable_text-1-en',
        ],
        'request' => ['field_editable_text' => ['Gamma']],
        'expected' => ['Gamma'],
      ],
      [
        'form_data' => [
          EditInPlaceFormBase::VAR_FIELD_NAME => 'field_editable_text',
          EditInPlaceFormBase::VAR_ENTITY_TYPE => 'entity_test',
          EditInPlaceFormBase::VAR_ENTITY_ID => '1',
          EditInPlaceFormBase::VAR_AJAX_REPLACE_ID => 'edit-in-place-replace-field_editable_text-1-en',
          'choice_lists' => [10 => [], 20 => []],
        ],
        'request' => [
          'in_place_field10' => ['1'],
          'in_place_field20' => '2',
        ],
        'expected' => ['1', '2'],
      ],
    ];

    foreach ($cases as $case) {
      $form_state = new FormState();
      $form_state->setBuildInfo(['args' => [$case['form_data']]]);
      $request = Request::create('/', 'POST', $case['request'] + [
        EditInPlaceFormBase::VAR_FIELD_NAME => 'name',
        EditInPlaceFormBase::VAR_ENTITY_TYPE => 'user',
        EditInPlaceFormBase::VAR_ENTITY_ID => '2',
        EditInPlaceFormBase::VAR_AJAX_REPLACE_ID => 'tampered',
        EditInPlaceFormBase::VAR_PARENT_IDS => '99',
      ]);

      $request_stack = $this->container->get('request_stack');
      $request_stack->push($request);
      try {
        $data = TestEditInPlaceStringForm::create($this->container)->processTestRequest($form_state);
      }
      finally {
        $request_stack->pop();
      }

      $this->assertSame('field_editable_text', $data[EditInPlaceFormBase::VAR_FIELD_NAME]);
      $this->assertSame('entity_test', $data[EditInPlaceFormBase::VAR_ENTITY_TYPE]);
      $this->assertSame('1', $data[EditInPlaceFormBase::VAR_ENTITY_ID]);
      $this->assertSame($case['expected'], $data[EditInPlaceFormBase::VAR_FIELD_VALUES]);
    }
  }

  /**
   * Invokes the protected response processor for focused kernel coverage.
   */
  protected function invokeProcessResponse(EditInPlaceStringForm $form, array $data): AjaxResponse {
    $method = new \ReflectionMethod($form, 'processResponse');
    return $method->invoke($form, $data);
  }

}

/**
 * Test form.
 */
class TestEditInPlaceStringForm extends EditInPlaceStringForm {

  public function processTestRequest(FormState $form_state): array {
    return $this->processRequest($form_state);
  }

  protected function loadEntity(array $data, AjaxResponse &$error_response): ?EntityInterface {
    return $this->entityTypeManager
      ->getStorage($data[self::VAR_ENTITY_TYPE])
      ->load($data[self::VAR_ENTITY_ID]);
  }

}
