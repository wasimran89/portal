<?php

namespace Drupal\Tests\webform_rest\Functional;

use Drupal\Tests\webform\Functional\WebformBrowserTestBase;
use Drupal\webform\Entity\Webform;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test the webform rest endpoints for fields.
 */
#[Group('webform_rest')]
#[RunTestsInSeparateProcesses]
class WebformRestFieldsTest extends WebformBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'webform',
    'webform_rest',
    'webform_rest_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected static $testWebforms = ['webform_rest_test'];

  /**
   * Tests a user who can neither submit nor configure the webform is denied.
   */
  public function testGetFieldsDenied(): void {
    $this->setCreateAccessRoles([]);
    $this->drupalLogin($this->drupalCreateUser(['restful get webform_rest_fields']));
    $this->getFields();
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests a user who can submit the webform can get its fields.
   */
  public function testGetFieldsWithSubmitAccess(): void {
    $this->drupalLogin($this->drupalCreateUser(['restful get webform_rest_fields']));
    $this->getFields();
    $this->assertFieldsResponse();
  }

  /**
   * Tests a user who can view the webform configuration can get its fields.
   */
  public function testGetFieldsWithConfigurationAccess(): void {
    $this->setCreateAccessRoles([]);
    $this->drupalLogin($this->drupalCreateUser(['restful get webform_rest_fields', 'access any webform configuration']));
    $this->getFields();
    // Webform caches configuration access per user, even when it is granted by
    // permission, so Dynamic Page Cache won't cache this response.
    $this->assertFieldsResponse(FALSE);
  }

  /**
   * Sets the roles allowed to submit the test webform.
   *
   * @param string[] $roles
   *   The role IDs.
   */
  protected function setCreateAccessRoles(array $roles): void {
    $webform = Webform::load('webform_rest_test');
    $access_rules = $webform->getAccessRules();
    $access_rules['create']['roles'] = $roles;
    $webform->setAccessRules($access_rules)->save();
  }

  /**
   * Requests the fields resource for the test webform.
   */
  protected function getFields(): void {
    $this->drupalGet('/webform_rest/webform_rest_test/fields', ['query' => ['_format' => 'hal_json']]);
  }

  /**
   * Asserts a successful fields response.
   *
   * @param bool $cacheable
   *   Whether the response should be cacheable by Dynamic Page Cache.
   */
  protected function assertFieldsResponse(bool $cacheable = TRUE): void {
    $this->assertSession()->statusCodeEquals(200);
    if ($cacheable) {
      $this->assertSession()->responseHeaderNotContains('X-Drupal-Dynamic-Cache', 'UNCACHEABLE');
    }
    $this->assertSession()->responseContains('"first_name":{"#title":"First name"');
    $this->assertSession()->responseContains('"last_name":{"#title":"Last name"');
  }

}
