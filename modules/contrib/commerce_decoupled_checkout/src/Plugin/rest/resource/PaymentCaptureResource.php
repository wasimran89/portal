<?php

namespace Drupal\commerce_decoupled_checkout\Plugin\rest\resource;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\commerce_payment\Exception\DeclineException;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\rest\Plugin\ResourceBase;
use Drupal\rest\ModifiedResourceResponse;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\LockedHttpException;

/**
 * Provides a resource for payments execution / finalization.
 *
 * @RestResource(
 *   id = "commerce_decoupled_checkout_payment_execute",
 *   label = @Translation("Commerce Payment execute"),
 *   uri_paths = {
 *     "create" = "/commerce/payment/capture/{order_id}/{payment_id}"
 *   }
 * )
 */
class PaymentCaptureResource extends ResourceBase {

  /**
   * Initiator of Lock mechanism for payment capture.
   *
   * @var boolean
   */
  protected $lockInitiator = FALSE;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The Lock service.
   *
   * @var \Drupal\Core\Lock\LockBackendInterface
   */
  protected $lock;

  /**
   * Constructs a new object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param array $serializer_formats
   *   The available serialization formats.
   * @param \Psr\Log\LoggerInterface $logger
   *   A logger instance.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Lock\LockBackendInterface $lock
   *   The Lock service.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, array $serializer_formats, LoggerInterface $logger, EntityTypeManagerInterface
  $entity_type_manager, LockBackendInterface $lock) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $serializer_formats, $logger);
    $this->entityTypeManager = $entity_type_manager;
    $this->lock = $lock;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->getParameter('serializer.formats'),
      $container->get('logger.factory')->get('commerce_decoupled_checkout'),
      $container->get('entity_type.manager'),
      $container->get('lock')
    );
  }

  /**
   * Captures / finalizes the started payment process.
   *
   * @param $order_id
   *   Commerce Order ID.
   *
   * @param $payment_id
   *   Commerce Payment ID.
   *
   * @return \Drupal\rest\ModifiedResourceResponse
   *   Result of payment capturing.
   */
  public function post($order_id, $payment_id) {
    try {
      // Load order and make sure it exists.
      /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
      $order = $this->entityTypeManager->getStorage('commerce_order')
        ->load($order_id);
      if (empty($order)) {
        throw new \Exception('Order ' . $order_id . ' does not exist.');
      }

      // Load payment and make sure it exists.
      /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
      $payment = $this->entityTypeManager->getStorage('commerce_payment')
        ->load($payment_id);
      if (empty($payment)) {
        throw new \Exception('Payment ' . $payment_id . ' does not exist.');
      }

      // Make sure that sent payment is for the order that was sent in the
      // payload.
      if ($order_id != $payment->getOrderId()) {
        throw new \Exception('Payment is attached to the different order.');
      }

      $lock_key = "commerce_decoupled_checkout_payment_processing_$payment_id";

      // Try to acquire lock if it is the initial payment capture request.
      // If another request is processing, wait or error.
      $lock_result = $this->acquireLock($lock_key);

      // Reload payment to get updated state in case it was already processed.
      $this->entityTypeManager->getStorage('commerce_payment')->resetCache([$payment_id]);
      /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
      $payment = $this->entityTypeManager->getStorage('commerce_payment')
        ->load($payment_id);

      // Check if payment is already completed (may have been completed by another request).
      $payment_state = $payment->getState();
      if ($payment_state->value == 'completed') {
        throw new ConflictHttpException('Already processed');
      }

      // If lock acquisition failed due to timeout, return 423.
      if ($lock_result === FALSE) {
        throw new LockedHttpException('Another capture request is still processing for payment ' . $payment_id . '. Please try again later.');
      }

      // No need to capture payment for completed/canceled orders.
      if ($order->getState()->value !== 'draft') {
        throw new \Exception('Order ' . $order_id . ' is not in the draft state.');
      }

      // Finalize the payment.
      /** @var \Drupal\commerce_payment\Entity\PaymentGatewayInterface $payment_gateway */
      $payment_gateway = $payment->getPaymentGateway();
      /** @var \Drupal\commerce_payment_example\Plugin\Commerce\PaymentGateway\OnsiteInterface $payment_gateway_plugin */
      $payment_gateway_plugin = $payment_gateway->getPlugin();
      $payment_gateway_plugin->capturePayment($payment);

      // Complete the order if the payment was successfully captured.
      $payment_state = $payment->getState();
      if ($payment_state->value == 'completed') {
        $order_state = $order->getState();
        $order_state_transitions = $order_state->getTransitions();
        if (!empty($order_state_transitions['place'])) {
          $order_state->applyTransition($order_state_transitions['place']);
        }

        // Add total paid amount.
        $order->setTotalPaid($order->getTotalPrice());

        // Finally save all changes to the order.
        $order->save();

        return new ModifiedResourceResponse('OK');
      }
    } catch (DeclineException $exception) {
      $this->logger->info($exception->getMessage());
      throw new BadRequestHttpException($exception->getMessage());
    } catch (ConflictHttpException $exception) {
      // The exception may happen when payment is already captured.
      $this->logger->info($exception->getMessage());
      throw new ConflictHttpException($exception->getMessage());
    } catch (LockedHttpException $exception) {
      // The exception may happen for concurrent requests when capture payment
      // is in process, and another requests waits more than 10 sec.
      $this->logger->error($exception->getMessage());
      throw new LockedHttpException($exception->getMessage());
    } catch (\Exception $exception) {
      $this->logger->error($exception->getMessage());
      throw new BadRequestHttpException($exception->getMessage());
    } finally {
      // Only process that introduced the lock should unlock it.
      if ($this->lockInitiator) {
        // Always release the lock, even if an exception occurred.
        $this->releaseLock($lock_key);
      }
    }

    // If the code execution ended up here, means that payment state is
    // not completed, therefore we still should return error.
    throw new BadRequestHttpException('Could not capture payment ' . $payment_id . ' for order ' . $order_id);
  }

  /**
   * Attempts to acquire a lock for payment processing.
   *
   * @param string $lock_key
   *   The state key for the lock.
   *
   * @return bool
   *   TRUE if lock was acquired, FALSE if timeout.
   */
  private function acquireLock($lock_key) {
    if (!$this->lock->acquire($lock_key, 60)) {
      // Add 10 sec timeout.
      $this->lock->wait($lock_key, 10);
      if(!$this->lock->acquire($lock_key, 60)) {
        return FALSE;
      }
    }
    $this->lockInitiator = TRUE;
    return TRUE;
  }

  /**
   * Releases the lock for payment processing.
   *
   * @param string $lock_key
   *   The state key for the lock.
   */
  private function releaseLock($lock_key) {
    $this->lock->release($lock_key);
  }
}
