<?php

namespace Drupal\webform_rest\Plugin\rest\resource;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\rest\Plugin\ResourceBase;
use Drupal\rest\Plugin\Type\ResourcePluginManager;
use Drupal\rest\ResourceResponse;
use Drupal\webform\Entity\Webform;
use Drupal\webform\WebformInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Creates a resource for retrieving webform submission data and fields.
 *
 * @RestResource(
 *   id = "webform_rest_complete_submission",
 *   label = @Translation("Webform submission and fields"),
 *   uri_paths = {
 *     "canonical" = "/webform_rest/{webform_id}/complete_submission/{uuid}"
 *   }
 * )
 */
class WebformCompleteSubmissionResource extends ResourceBase {

  /**
   * The entity type manager object.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The resource plugin manager.
   *
   * @var \Drupal\rest\Plugin\Type\ResourcePluginManager
   */
  protected ResourcePluginManager $resourcePluginManager;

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
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->resourcePluginManager = $container->get('plugin.manager.rest');
    $instance->currentUser = $container->get('current_user');
    return $instance;
  }

  /**
   * Retrieve webform fields and submission data.
   *
   * @param string $webform_id
   *   Webform ID.
   * @param string $uuid
   *   Webform Submission UUID.
   *
   * @return \Drupal\rest\ResourceResponse|\Drupal\rest\ModifiedResourceResponse
   *   HTTP response object containing webform submission. A
   *   ModifiedResourceResponse is returned for error conditions that depend
   *   on the current user's permissions, since those responses must never be
   *   cached.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\HttpException
   *   Throws HttpException in case of error.
   */
  public function get($webform_id, $uuid) {
    if (empty($webform_id) || empty($uuid)) {
      $errors = [
        'error' => [
          'message' => $this->t('Both webform ID and submission UUID are required.'),
        ],
      ];
      return new ResourceResponse($errors, 400);
    }

    // Get webform submission results from Webform Submission Resource.
    $webform_submission = $this->entityTypeManager->getStorage('webform_submission')->loadByProperties(['uuid' => $uuid]);
    if (empty($webform_submission)) {
      $errors = [
        'error' => [
          'message' => $this->t('Invalid submission UUID.'),
        ],
      ];
      return new ResourceResponse($errors, 400);
    }
    $webform_submission = reset($webform_submission);

    // Get webform entity.
    $webform = Webform::load($webform_id);
    if (!$webform instanceof WebformInterface) {
      $errors = [
        'error' => [
          'message' => $this->t('Invalid webform ID.'),
        ],
      ];
      return new ResourceResponse($errors, 400);
    }

    // Check that the submission actually belongs to the given webform.
    $submission_webform_id = $webform_submission->get('webform_id')->getString();
    if ($submission_webform_id !== $webform_id) {
      throw new NotFoundHttpException("Can't load webform submission.");
    }

    // Check that the current user is allowed to view both the webform's
    // configuration/structure and the specific submission's data.
    if (!$webform->access('view', $this->currentUser) || !$webform_submission->access('view', $this->currentUser)) {
      throw new AccessDeniedHttpException('Access denied to webform or submission.');
    }

    $submissionData = $webform_submission->getData();

    // Get webform fields/structure from Webform Fields Resource.
    /** @var \Drupal\webform_rest\Plugin\rest\resource\WebformFieldsResource $webformFieldsResource */
    $webformFieldsResource = $this->resourcePluginManager->createInstance('webform_rest_fields', $this->configuration);
    $fields = $webformFieldsResource->get($webform_id);
    $fieldsData = $fields->getResponseData();

    // Get webform title.
    $title = $webform->label();
    $result = $this->buildResponse($fieldsData, $submissionData);
    $response = new ResourceResponse([
      'title' => $title,
      'processed_submission' => $result,
      'webform_submission' => $submissionData,
    ]);
    $response->addCacheableDependency($webform);
    $response->addCacheableDependency($webform_submission);
    return $response;
  }

  /**
   * Create an array from the form field structure and submission.
   *
   * Fill the fields with the input values.
   *
   * @return array|null
   *   Response.
   */
  private function buildResponse($fields, $submission) {
    $result = $fields;
    foreach ($fields as $k => $v) {
      if (isset($v['#title']) && isset($v['#type'])) {
        $result[$k] = $this->buildResponse($v, $submission);
        $result[$k]['value'] = $submission[$v['#webform_key']] ?? NULL;
      }
    }

    return $result;
  }

}
