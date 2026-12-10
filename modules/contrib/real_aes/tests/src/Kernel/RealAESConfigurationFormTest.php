<?php

declare(strict_types=1);

namespace Drupal\Tests\real_aes\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;
use Drupal\real_aes\Plugin\EncryptionMethod\RealAESEncryptionMethod;

/**
 * Tests the RealAESEncryptionMethod configuration form validation.
 *
 * @coversDefaultClass \Drupal\real_aes\Plugin\EncryptionMethod\RealAESEncryptionMethod
 */
#[Group('real_aes')]
#[RunTestsInSeparateProcesses]
class RealAESConfigurationFormTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'key',
    'encrypt',
    'real_aes',
  ];

  /**
   * The encryption method plugin under test.
   *
   * @var \Drupal\real_aes\Plugin\EncryptionMethod\RealAESEncryptionMethod
   */
  protected RealAESEncryptionMethod $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->plugin = $this->container->get('plugin.manager.encrypt.encryption_methods')
      ->createInstance('real_aes');
  }

  /**
   * Creates an encryption key of the given size in bits.
   *
   * @param string $id
   *   The key entity ID.
   * @param int $keySizeBits
   *   The key size in bits.
   *
   * @return \Drupal\key\Entity\Key
   *   The saved key entity.
   */
  protected function createEncryptionKey(string $id, int $keySizeBits): Key {
    $key = Key::create([
      'id' => $id,
      'label' => $id,
      'key_type' => 'encryption',
      'key_type_settings' => ['key_size' => $keySizeBits],
      'key_provider' => 'config',
      'key_provider_settings' => [
        'key_value' => base64_encode(random_bytes($keySizeBits / 8)),
        'base64_encoded' => TRUE,
      ],
    ]);
    $key->save();

    return $key;
  }

  /**
   * Builds a form state whose user input selects the given key.
   *
   * @param string $keyId
   *   The encryption key entity ID.
   *
   * @return \Drupal\Core\Form\FormState
   *   The populated form state.
   */
  protected function formStateForKey(string $keyId): FormState {
    $form_state = new FormState();
    $form_state->setUserInput(['encryption_key' => $keyId]);

    return $form_state;
  }

  /**
   * Tests that a 256-bit key passes validation.
   *
   * @covers ::validateConfigurationForm
   */
  public function testValidateAcceptsCorrectKeySize(): void {
    $this->createEncryptionKey('valid_256', 256);
    $form = [];
    $form_state = $this->formStateForKey('valid_256');

    $this->plugin->validateConfigurationForm($form, $form_state);

    $this->assertSame([], $form_state->getErrors());
  }

  /**
   * Tests that a key that is not 256 bits is rejected.
   *
   * @covers ::validateConfigurationForm
   */
  public function testValidateRejectsWrongKeySize(): void {
    $this->createEncryptionKey('invalid_128', 128);
    $form = [];
    $form_state = $this->formStateForKey('invalid_128');

    $this->plugin->validateConfigurationForm($form, $form_state);

    $errors = $form_state->getErrors();
    $this->assertArrayHasKey('encryption_key', $errors);
    $this->assertSame(
      'Incorrect encryption key size. AES encryption requires a 256-bit key.',
      (string) $errors['encryption_key'],
    );
  }

}
