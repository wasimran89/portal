<?php

namespace Drupal\Tests\webform_rest\Functional;

use Drupal\Component\Serialization\Json;
use Drupal\Tests\webform\Functional\WebformBrowserTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test the webform rest endpoints for complete submissions.
 */
#[Group('webform_rest')]
#[RunTestsInSeparateProcesses]
class WebformRestCompleteSubmissionTest extends WebformBrowserTestBase {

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
   * Test method GET complete submission resource.
   */
  public function testWebformRestGetCompleteSubmission() {
    $owner = $this->drupalCreateUser([
      'access any webform configuration',
      'view any webform submission',
      'restful get webform_rest_complete_submission',
    ]);
    $this->drupalLogin($owner);
    $webform = Webform::load('webform_rest_test');
    $sid = $this->postSubmission($webform, [
      'first_name' => 'John',
      'last_name' => 'Smith',
    ]);
    $webform_submission = WebformSubmission::load($sid);
    $uuid = $webform_submission->uuid();

    // A user with permission to call the REST endpoint, but without
    // permission to view the webform's configuration or the submission,
    // should be denied, even though the submission exists.
    $account = $this->drupalCreateUser(['restful get webform_rest_complete_submission']);
    $this->drupalLogin($account);
    $this->drupalGet("/webform_rest/webform_rest_test/complete_submission/$uuid", ['query' => ['_format' => 'hal_json']]);
    $this->assertSession()->statusCodeEquals(403);

    // The owner, who has the required permissions, should be allowed.
    $this->drupalLogin($owner);
    $result = $this->drupalGet("/webform_rest/webform_rest_test/complete_submission/$uuid", ['query' => ['_format' => 'hal_json']]);
    $created_response = Json::decode($result);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseHeaderNotContains('X-Drupal-Dynamic-Cache', 'UNCACHEABLE');
    $this->assertSession()->responseContains('"title":"Test: Webform rest"');
    $this->assertSession()->responseContains('"first_name":{"#title":"First name"');
    $this->assertSession()->responseContains('"last_name":{"#title":"Last name"');
    $this->assertArrayHasKey('processed_submission', $created_response);
    $this->assertArrayHasKey('first_name', $created_response['processed_submission']);
    $this->assertArrayHasKey('last_name', $created_response['processed_submission']);
    $this->assertArrayHasKey('value', $created_response['processed_submission']['first_name']);
    $this->assertArrayHasKey('value', $created_response['processed_submission']['last_name']);
    $this->assertEquals('John', $created_response['processed_submission']['first_name']['value']);
    $this->assertEquals('Smith', $created_response['processed_submission']['last_name']['value']);
  }

  /**
   * Test method GET complete submission resource with mismatched webform ID.
   */
  public function testWebformRestGetCompleteSubmissionWrongWebform() {
    $this->drupalLogin($this->rootUser);

    // Create a submission that belongs to the "contact" webform, which
    // ships with the Webform module.
    $webform_submission = WebformSubmission::create([
      'webform_id' => 'contact',
      'data' => [
        'subject' => 'Wrong webform test',
        'message' => 'This submission does not belong to webform_rest_test.',
      ],
    ]);
    $webform_submission->save();
    $uuid = $webform_submission->uuid();

    // Requesting the "contact" submission via the "webform_rest_test"
    // webform ID must fail, since the submission does not belong to it.
    $this->drupalGet("/webform_rest/webform_rest_test/complete_submission/$uuid", ['query' => ['_format' => 'hal_json']]);
    $this->assertSession()->statusCodeEquals(404);
  }

}
