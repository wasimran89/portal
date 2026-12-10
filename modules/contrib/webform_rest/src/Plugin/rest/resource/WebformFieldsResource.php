<?php

namespace Drupal\webform_rest\Plugin\rest\resource;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\rest\Plugin\ResourceBase;
use Drupal\rest\ResourceResponse;
use Drupal\webform\Entity\Webform;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Creates a resource for retrieving webform elements.
 *
 * @RestResource(
 *   id = "webform_rest_fields",
 *   label = @Translation("Webform Fields"),
 *   uri_paths = {
 *     "canonical" = "/webform_rest/{webform_id}/fields"
 *   }
 * )
 */
class WebformFieldsResource extends ResourceBase {

  /**
   * The token manager.
   *
   * @var \Drupal\webform\WebformTokenManagerInterface
   */
  protected $tokenManager;

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected AccountProxyInterface $currentUser;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->tokenManager = $container->get('webform.token_manager');
    $instance->currentUser = $container->get('current_user');
    return $instance;
  }

  /**
   * Responds to GET requests, returns webform elements.
   *
   * @param string $webform_id
   *   Webform ID.
   *
   * @return \Drupal\rest\ResourceResponse
   *   HTTP response object containing webform elements.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\HttpException
   *   Throws HttpException in case of error.
   */
  public function get($webform_id) {
    if (empty($webform_id)) {
      throw new BadRequestHttpException("Webform ID wasn't provided");
    }

    // Load the webform.
    $webform = Webform::load($webform_id);

    // Basic check to see if something's returned.
    if ($webform) {
      // Check that the current user is allowed to view the webform's
      // configuration or submit the webform. Anyone who can fill in a webform
      // can see its elements, which mirrors Webform's own HTML access check.
      $access = $webform->access('view', $this->currentUser, TRUE)
        ->orIf($webform->access('submission_create', $this->currentUser, TRUE));
      if (!$access->isAllowed()) {
        throw new AccessDeniedHttpException("Access denied to webform fields.");
      }

      // Return only the form elements.
      $elements = $webform->getElementsInitialized();
      $elements = $this->tokenManager->replace($elements, $webform);
      $response = new ResourceResponse($elements);
      $response->addCacheableDependency($webform);
      $response->addCacheableDependency($access);
      return $response;
    }

    throw new NotFoundHttpException("Can't load webform.");
  }

}
