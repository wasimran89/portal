<?php

declare(strict_types=1);

namespace Drupal\Tests\real_aes\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests discovery of the Real AES requirements hooks.
 */
#[Group('real_aes')]
#[RunTestsInSeparateProcesses]
class RealAESRequirementsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'real_aes',
  ];

  /**
   * Tests that requirements report the library as installed.
   */
  public function testRequirementsLibraryInstalled(): void {
    $module_handler = \Drupal::moduleHandler();
    foreach (['runtime_requirements', 'update_requirements'] as $hook) {
      $requirements = $module_handler->invoke('real_aes', $hook);
      $this->assertSame(['real_aes_library'], array_keys($requirements));
      $entry = $requirements['real_aes_library'];
      $this->assertSame(RequirementSeverity::OK, $entry['severity']);
      $this->assertSame('Defuse PHP-Encryption library', (string) $entry['title']);
      $this->assertSame('Installed', (string) $entry['value']);
      $this->assertArrayNotHasKey('description', $entry);
    }

    $module_handler->loadInclude('real_aes', 'install');
    foreach (['install', 'runtime', 'update'] as $phase) {
      $this->assertSame([], real_aes_requirements($phase));
    }
  }

}
