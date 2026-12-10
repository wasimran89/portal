<?php

declare(strict_types=1);

namespace Drupal\Tests\commerce\Kernel;

use Drupal\KernelTests\KernelTestBase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * Tests the inbox message fetcher.
 *
 * @coversDefaultClass \Drupal\commerce\InboxMessageFetcher
 * @group commerce
 */
class InboxMessageFetcherTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('commerce', ['commerce_inbox_message']);
  }

  /**
   * Tests that re-fetching a message preserves its state.
   *
   * @covers ::fetch
   */
  public function testRefetchPreservesState(): void {
    $feed = json_encode([
      [
        'id' => 'message.1',
        'subject' => 'Subject',
        'message' => 'Message',
        'cta_text' => 'CTA',
        'cta_link' => 'https://example.com',
        'send_date' => 1,
        'dependencies' => [],
      ],
    ]);
    // Each fetch reads the body stream, so every request needs its own response.
    $responses = array_map(fn () => new Response(200, [], $feed), range(1, 3));
    $this->container->set('http_client', new Client([
      'handler' => HandlerStack::create(new MockHandler($responses)),
    ]));
    /** @var \Drupal\commerce\InboxMessageFetcherInterface $fetcher */
    $fetcher = $this->container->get('commerce.inbox_message_fetcher');
    /** @var \Drupal\commerce\InboxMessageStorageInterface $storage */
    $storage = $this->container->get('commerce.inbox_message_storage');
    $state = $this->container->get('state');

    $fetcher->fetch();
    $this->assertEquals('unread', $storage->loadMultiple()[0]->state);

    foreach (['read', 'dismissed'] as $message_state) {
      $storage->setState('message.1', $message_state);
      // Bypass the once-a-day throttling.
      $state->delete('commerce.inbox_messages_cron_last');
      $fetcher->fetch();
      $messages = $storage->loadMultiple();
      $this->assertCount(1, $messages);
      $this->assertEquals($message_state, $messages[0]->state);
    }
  }

}
