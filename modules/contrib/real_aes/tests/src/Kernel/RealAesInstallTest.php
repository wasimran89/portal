<?php

declare(strict_types=1);

namespace Drupal\Tests\real_aes\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\KernelTests\KernelTestBase;

/**
 * Test installation and uninstallation.
 */
#[Group('real_aes')]
#[RunTestsInSeparateProcesses]
class RealAesInstallTest extends KernelTestBase {

  private const string MODULE_NAME = 'real_aes';

  /**
   * Tests requirements discovery before the module is installed.
   */
  public function testInstallRequirements(): void {
    $this->assertFalse(\Drupal::moduleHandler()->moduleExists(self::MODULE_NAME));
    require_once $this->root . '/core/includes/install.inc';
    $extension = $this->container->get('extension.list.module')->get(self::MODULE_NAME);
    $requirements = install_check_class_requirements($extension);

    $this->assertSame(['real_aes_library'], array_keys($requirements));
    $entry = $requirements['real_aes_library'];
    $this->assertSame(RequirementSeverity::OK, $entry['severity']);
    $this->assertSame('Defuse PHP-Encryption library', (string) $entry['title']);
    $this->assertSame('Installed', (string) $entry['value']);
    $this->assertArrayNotHasKey('description', $entry);
    $this->assertFalse(\Drupal::moduleHandler()->moduleExists(self::MODULE_NAME));
  }

  /**
   * Test that the module can be installed and uninstalled.
   */
  public function testInstallUninstall(): void {
    $moduleInstaller = \Drupal::service('module_installer');

    $moduleInstaller->install([self::MODULE_NAME]);
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists(self::MODULE_NAME));

    $moduleInstaller->uninstall([self::MODULE_NAME]);
    $this->assertFalse(\Drupal::moduleHandler()->moduleExists(self::MODULE_NAME));

    // Verify the module can be reinstalled cleanly.
    $moduleInstaller->install([self::MODULE_NAME]);
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists(self::MODULE_NAME));

    $moduleInstaller->uninstall([self::MODULE_NAME]);
    $this->assertFalse(\Drupal::moduleHandler()->moduleExists(self::MODULE_NAME));
  }

}
