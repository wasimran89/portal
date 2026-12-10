<?php

namespace Drupal\edit_in_place_field\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for the edit_in_place_field module.
 */
class EditInPlaceFieldHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      case 'help.page.edit_in_place_field':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('Formatter Edit in place functionalities.') . '</p>';
        return $output;
    }

    return NULL;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    return [
      'edit_in_place_reference_label' => [
        'template' => 'edit-in-place-reference-label',
        'render element' => 'requirements',
        'variables' => [
          'labels' => NULL,
        ],
      ],
      'edit_in_place_reference_with_parent_label' => [
        'template' => 'edit-in-place-reference-with-parent-label',
        'render element' => 'requirements',
        'variables' => [
          'entities' => NULL,
          'entity_type' => NULL,
          'field_name' => NULL,
          'entity_id' => NULL,
          'lang_code' => NULL,
        ],
      ],
      'edit_in_place_string_values' => [
        'template' => 'edit-in-place-string-values',
        'render element' => 'requirements',
        'variables' => [
          'values' => NULL,
          'multiple' => FALSE,
        ],
      ],
    ];
  }

}
