<?php

namespace Drupal\edit_in_place_field\Ajax;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Ajax\InsertCommand;
use Drupal\Core\Render\Element\StatusMessages;

class StatusMessageCommand extends InsertCommand {

  /**
   * StatusMessageCommand constructor.
   *
   * @param string $message_type
   *   Message type like Messenger::TYPE_WARNING.
   * @param \Drupal\Component\Render\MarkupInterface $message
   *   String object implementing MarkupInterface.
   */
  public function __construct($message_type, MarkupInterface $message) {
    $messenger = \Drupal::messenger();
    $messenger->addMessage($message, $message_type);
    $render = StatusMessages::renderMessages($message_type);
    $messenger->deleteAll();

    /** @var \Drupal\Core\Render\RendererInterface $renderer */
    $renderer = \Drupal::service('renderer');
    $html = method_exists($renderer, 'renderInIsolation')
      ? $renderer->renderInIsolation($render)
      : $renderer->renderRoot($render);

    parent::__construct($this->getMessageRegion(), (string) $html);
  }

  /**
   * Get the selector used to render the message status block.
   *
   * @return string
   *   CSS selector.
   */
  protected function getMessageRegion() {
    // The block module is not required by this module and is often not enabled
    // in kernel tests. Fall back to Drupal core's messages placeholder selector
    // instead of assuming the block entity type exists.
    if (!\Drupal::moduleHandler()->moduleExists('block')) {
      return '[data-drupal-messages]';
    }

    /** @var \Drupal\Core\Theme\ThemeManagerInterface $theme_manager */
    $theme_manager = \Drupal::service('theme.manager');
    $active_theme_name = $theme_manager->getActiveTheme()->getName();
    $blocks = \Drupal::entityTypeManager()->getStorage('block')->loadByProperties([
      'plugin' => 'system_messages_block',
    ]);

    $current_messages_block = $blocks[$active_theme_name . '_messages'] ?? reset($blocks);
    if ($current_messages_block && method_exists($current_messages_block, 'getRegion')) {
      return 'div.region.region-' . $current_messages_block->getRegion();
    }

    // Minimal themes or sites without a messages block can still receive the
    // AJAX status message through Drupal core's messages placeholder.
    return '[data-drupal-messages]';
  }

}
