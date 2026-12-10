<?php

namespace Drupal\Tests\commerce_order\Kernel;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_order\Exception\OrderVersionMismatchException;
use Drupal\commerce_price\Price;

/**
 * Tests order locking.
 *
 * @group commerce
 */
class OrderLockingTest extends OrderKernelTestBase {

  /**
   * A test user to be used as orders customer.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $user;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->user = $this->createUser();
  }

  /**
   * Tests our OrderVersion constraint is available.
   */
  public function testOrderConstraintDefinition() {
    // Ensure our OrderVersion constraint is available.
    $entity_type_manager = $this->container->get('entity_type.manager');
    $order_type = $entity_type_manager->getDefinition('commerce_order');
    $default_constraints = [
      'OrderVersion' => [],
      // Added to all ContentEntity implementations.
      'EntityUntranslatableFields' => NULL,
    ];
    $this->assertEquals($default_constraints, $order_type->getConstraints());
  }

  /**
   * Tests order constraints are validated.
   */
  public function testOrderConstraintValidation() {
    /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
    $order = Order::create([
      'type' => 'default',
      'mail' => $this->user->getEmail(),
      'uid' => $this->user->id(),
      'store_id' => $this->store->id(),
    ]);
    $constraint_violations = $order->validate()->getEntityViolations();
    $this->assertEquals(0, $constraint_violations->count());
    $order->save();
    $this->assertEquals(1, $order->getVersion());

    (function ($order_id) {
      $order = Order::load($order_id);
      assert($order instanceof OrderInterface);
      $order->addItem(OrderItem::create([
        'type' => 'test',
        'quantity' => 1,
        'unit_price' => new Price('12.00', 'USD'),
      ]));
      $order->save();
      $this->assertEquals(2, $order->getVersion());
    })($order->id());

    $constraint_violations = $order->validate()->getEntityViolations();
    $this->assertEquals(1, $constraint_violations->count());
    $entity_constraint_violation = $constraint_violations->get(0);
    $this->assertEquals('The order has either been modified by another user, or you have already submitted modifications. As a result, your changes cannot be saved.', $entity_constraint_violation->getMessage());
  }

  /**
   * Tests exception is thrown on save.
   */
  public function testOrderVersionMismatchException() {
    /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
    $order = Order::create([
      'type' => 'default',
      'mail' => $this->user->getEmail(),
      'uid' => $this->user->id(),
      'store_id' => $this->store->id(),
    ]);
    $order->save();
    $this->assertEquals(1, $order->getVersion());

    (function ($order_id) {
      $order = Order::load($order_id);
      assert($order instanceof OrderInterface);
      $order->addItem(OrderItem::create([
        'type' => 'test',
        'quantity' => 1,
        'unit_price' => new Price('12.00', 'USD'),
      ]));
      $order->save();
      $this->assertEquals(2, $order->getVersion());
    })($order->id());

    try {
      $order->save();
      $this->fail('Expected OrderVersionMismatchException exception');
    }
    catch (EntityStorageException $e) {
      $this->assertEquals(sprintf('Attempted to save order %s with version %s. Current version is %s.', $order->id(), $order->getVersion(), $order->original->getVersion()), $e->getMessage());
      $original = $e->getPrevious();
      $this->assertInstanceOf(OrderVersionMismatchException::class, $original);
    }
  }

  /**
   * Tests loadForUpdate() is not served from a stale persistent cache.
   *
   * The persistent entity cache is shared between processes. A request that
   * loads an order concurrently with another process saving it can write the
   * pre-save copy of the order back into the persistent cache after the save
   * invalidated it. loadUnchanged() only resets the static entity cache, so
   * loadForUpdate() would return the stale copy: its version matches the
   * version of the entity that a subsequent save compares against (both come
   * from the same cache entry), so saving silently overwrites the committed
   * changes instead of throwing an OrderVersionMismatchException.
   */
  public function testLoadForUpdateSkipsStalePersistentCache(): void {
    /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
    $order = Order::create([
      'type' => 'default',
      'mail' => $this->user->getEmail(),
      'uid' => $this->user->id(),
      'store_id' => $this->store->id(),
    ]);
    $order->save();
    $this->assertEquals(1, $order->getVersion());

    /** @var \Drupal\commerce_order\OrderStorageInterface $order_storage */
    $order_storage = $this->container->get('entity_type.manager')->getStorage('commerce_order');
    // A concurrent request loads the order just before another process
    // modifies it. This is the copy that will be written back into the
    // persistent cache. It is cloned because the concurrent request holds
    // its own instance, while loadUnchanged() also places the loaded entity
    // in the static cache of this process.
    $stale_order = clone $order_storage->loadUnchanged($order->id());

    // Another process modifies and saves the order.
    (function ($order_id) {
      $order = Order::load($order_id);
      assert($order instanceof OrderInterface);
      $order->addItem(OrderItem::create([
        'type' => 'test',
        'quantity' => 1,
        'unit_price' => new Price('12.00', 'USD'),
      ]));
      $order->save();
      $this->assertEquals(2, $order->getVersion());
    })($order->id());

    // The save invalidated the persistent cache entry. Simulate the slower
    // concurrent request writing its stale copy back afterwards, using the
    // cache ID and tags of ContentEntityStorageBase::setPersistentCache().
    $this->container->get('cache.entity')->set('values:commerce_order:' . $order->id(), $stale_order, CacheBackendInterface::CACHE_PERMANENT, [
      'commerce_order_values',
      'entity_field_info',
    ]);
    // Reset the static entity cache so the next load is served from the
    // persistent cache, as it would be in a new request.
    $this->container->get('entity.memory_cache')->deleteAll();

    // loadForUpdate() must return the currently committed version of the
    // order, not the stale persistently cached copy.
    $loaded_order = $order_storage->loadForUpdate($order->id());
    $this->assertEquals(2, $loaded_order->getVersion());
    $this->assertCount(1, $loaded_order->getItems());
    $order_storage->releaseLock($order->id());
  }

  /**
   * Tests that saving an order loaded from a stale persistent cache fails.
   *
   * Saving fills $order->original through loadUnchanged(). It must come from
   * the database, otherwise the version check compares the stale order with
   * itself and the save silently reverts the committed changes.
   */
  public function testSaveDetectsStalePersistentCache(): void {
    $order = Order::create([
      'type' => 'default',
      'mail' => $this->user->getEmail(),
      'uid' => $this->user->id(),
      'store_id' => $this->store->id(),
    ]);
    $order->save();
    /** @var \Drupal\commerce_order\OrderStorageInterface $order_storage */
    $order_storage = $this->container->get('entity_type.manager')->getStorage('commerce_order');
    $stale_order = clone $order_storage->loadUnchanged($order->id());

    // Another process modifies and saves the order.
    $other_order = $order_storage->loadUnchanged($order->id());
    $other_order->addItem(OrderItem::create([
      'type' => 'test',
      'quantity' => 1,
      'unit_price' => new Price('12.00', 'USD'),
    ]));
    $other_order->save();
    $this->assertEquals(2, $other_order->getVersion());

    // A slower concurrent request writes its stale copy back into the
    // persistent cache, then a new request loads the order from it.
    $this->container->get('cache.entity')->set('values:commerce_order:' . $order->id(), $stale_order, CacheBackendInterface::CACHE_PERMANENT, [
      'commerce_order_values',
      'entity_field_info',
    ]);
    $this->container->get('entity.memory_cache')->deleteAll();
    $order = Order::load($order->id());
    $this->assertEquals(1, $order->getVersion());

    try {
      $order->save();
      $this->fail('Expected OrderVersionMismatchException exception');
    }
    catch (EntityStorageException $e) {
      $this->assertInstanceOf(OrderVersionMismatchException::class, $e->getPrevious());
    }
  }

  /**
   * Tests that saving a locked order still checks the current version.
   *
   * The lock does not stop every other writer: it expires, and with
   * "log_version_mismatch" saving a locked order is only logged. The saved
   * order must be compared with the database, not with the copy loaded when
   * the lock was acquired.
   */
  public function testLockedSaveDetectsConcurrentChanges(): void {
    $order = Order::create([
      'type' => 'default',
      'mail' => $this->user->getEmail(),
      'uid' => $this->user->id(),
      'store_id' => $this->store->id(),
    ]);
    $order->save();
    /** @var \Drupal\commerce_order\OrderStorageInterface $order_storage */
    $order_storage = $this->container->get('entity_type.manager')->getStorage('commerce_order');
    $locked_order = $order_storage->loadForUpdate($order->id());

    // Another writer saves the order while the lock no longer protects it.
    $other_order = $order_storage->loadUnchanged($order->id());
    $other_order->addItem(OrderItem::create([
      'type' => 'test',
      'quantity' => 1,
      'unit_price' => new Price('12.00', 'USD'),
    ]));
    $other_order->save();
    $this->assertEquals(2, $other_order->getVersion());

    try {
      $locked_order->save();
      $this->fail('Expected OrderVersionMismatchException exception');
    }
    catch (EntityStorageException $e) {
      $this->assertInstanceOf(OrderVersionMismatchException::class, $e->getPrevious());
    }
    $order_storage->releaseLock($order->id());
  }

}
