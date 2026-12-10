<?php

namespace Drupal\Tests\webform_rest\Functional;

use Drupal\Tests\webform\Functional\WebformBrowserTestBase;
use Drupal\webform\Entity\Webform;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test the webform rest endpoints for elements.
 */
#[Group('webform_rest')]
#[RunTestsInSeparateProcesses]
class WebformRestElementsTest extends WebformBrowserTestBase {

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
  public function testGetElementsDenied(): void {
    $this->setCreateAccessRoles([]);
    $this->drupalLogin($this->drupalCreateUser(['restful get webform_rest_elements']));
    $this->getElements();
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests a user who can submit the webform can get its elements.
   */
  public function testGetElementsWithSubmitAccess(): void {
    $this->drupalLogin($this->drupalCreateUser(['restful get webform_rest_elements']));
    $this->getElements();
    $this->assertElementsResponse();
  }

  /**
   * Tests a user who can view the webform configuration can get its elements.
   */
  public function testGetElementsWithConfigurationAccess(): void {
    $this->setCreateAccessRoles([]);
    $this->drupalLogin($this->drupalCreateUser(['restful get webform_rest_elements', 'access any webform configuration']));
    $this->getElements();
    // Webform caches configuration access per user, even when it is granted by
    // permission, so Dynamic Page Cache won't cache this response.
    $this->assertElementsResponse(FALSE);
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
   * Requests the elements resource for the test webform.
   */
  protected function getElements(): void {
    $this->drupalGet('/webform_rest/webform_rest_test/elements', ['query' => ['_format' => 'hal_json']]);
  }

  /**
   * Asserts a successful elements response.
   *
   * @param bool $cacheable
   *   Whether the response should be cacheable by Dynamic Page Cache.
   */
  protected function assertElementsResponse(bool $cacheable = TRUE): void {
    $this->assertSession()->statusCodeEquals(200);
    if ($cacheable) {
      $this->assertSession()->responseHeaderNotContains('X-Drupal-Dynamic-Cache', 'UNCACHEABLE');
    }
    $this->assertSession()->responseContains('"first_name":{"#title":"First name"');
    $this->assertSession()->responseContains('"last_name":{"#title":"Last name"');
  }

}
