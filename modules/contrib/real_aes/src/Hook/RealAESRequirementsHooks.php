<?php

namespace Drupal\real_aes\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\real_aes\Install\Requirements\RealAESRequirements;

/**
 * Provides runtime and update requirements for Real AES.
 */
class RealAESRequirementsHooks {

  /**
   * Implements hook_runtime_requirements() and hook_update_requirements().
   */
  #[Hook('runtime_requirements')]
  #[Hook('update_requirements')]
  public function requirements(): array {
    return RealAESRequirements::getRequirements();
  }

}
