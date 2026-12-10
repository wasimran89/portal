<?php

namespace Drupal\Tests\edit_in_place_field\Kernel;

use Drupal\edit_in_place_field\Hook\EditInPlaceFieldHooks;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests hook implementations and their backwards-compatible shims.
 *
 * @group edit_in_place_field
 */
#[RunTestsInSeparateProcesses]
class EditInPlaceFieldHooksTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'edit_in_place_field',
  ];

  /**
   * Tests the help and theme hook service implementations.
   */
  public function testHookServiceImplementations(): void {
    /** @var \Drupal\edit_in_place_field\Hook\EditInPlaceFieldHooks $hooks */
    $hooks = $this->container->get(EditInPlaceFieldHooks::class);

    $help = $hooks->help('help.page.edit_in_place_field', $this->container->get('current_route_match'));
    $this->assertStringContainsString('About', $help);
    $this->assertStringContainsString('Formatter Edit in place functionalities.', $help);
    $this->assertNull($hooks->help('entity.node.canonical', $this->container->get('current_route_match')));

    $theme = $hooks->theme([], 'module', 'stark', $this->container->get('extension.list.module')->getPath('edit_in_place_field'));
    $this->assertArrayHasKey('edit_in_place_reference_label', $theme);
    $this->assertArrayHasKey('edit_in_place_reference_with_parent_label', $theme);
    $this->assertArrayHasKey('edit_in_place_string_values', $theme);
    $this->assertSame('edit-in-place-string-values', $theme['edit_in_place_string_values']['template']);
  }

  /**
   * Tests procedural hook shims still delegate for Drupal 10.3/11.0 BC.
   */
  public function testLegacyHookShimsDelegateToService(): void {
    $theme = edit_in_place_field_theme([], 'module', 'stark', $this->container->get('extension.list.module')->getPath('edit_in_place_field'));
    $this->assertArrayHasKey('edit_in_place_string_values', $theme);

    $help = edit_in_place_field_help('help.page.edit_in_place_field', $this->container->get('current_route_match'));
    $this->assertStringContainsString('Formatter Edit in place functionalities.', $help);
  }

}
