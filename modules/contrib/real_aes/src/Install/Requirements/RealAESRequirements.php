<?php

namespace Drupal\real_aes\Install\Requirements;

use Drupal\Core\Extension\InstallRequirementsInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;

/**
 * Checks for the Defuse library before Real AES is installed.
 *
 * Keep this check in sync with real_aes_requirements() for older Drupal
 * versions.
 */
class RealAESRequirements implements InstallRequirementsInterface {

  /**
   * {@inheritdoc}
   */
  public static function getRequirements(): array {
    $requirements['real_aes_library'] = [
      'title' => t('Defuse PHP-Encryption library'),
    ];

    if (class_exists('\Defuse\Crypto\Crypto')) {
      $requirements['real_aes_library']['value'] = t('Installed');
      $requirements['real_aes_library']['severity'] = RequirementSeverity::OK;
    }
    else {
      $requirements['real_aes_library']['value'] = t('Not Installed');
      $requirements['real_aes_library']['severity'] = RequirementSeverity::Error;
      $requirements['real_aes_library']['description'] = t('Please install the Defuse PHP-encryption library via Composer. See README.md.');
    }

    return $requirements;
  }

}
