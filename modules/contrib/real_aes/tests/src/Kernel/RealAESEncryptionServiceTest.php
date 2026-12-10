<?php

declare(strict_types=1);

namespace Drupal\Tests\real_aes\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Defuse\Crypto\Key as DefuseKey;
use Drupal\encrypt\Entity\EncryptionProfile;
use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;

/**
 * Tests Real AES through Drupal's encryption service.
 */
#[Group('real_aes')]
#[RunTestsInSeparateProcesses]
class RealAESEncryptionServiceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'key',
    'encrypt',
    'real_aes',
  ];

  /**
   * Tests encryption and decryption through an encryption profile.
   */
  public function testEncryptDecryptThroughService(): void {
    $key = Key::create([
      'id' => 'real_aes_test_key',
      'label' => 'Real AES test key',
      'key_type' => 'encryption',
      'key_type_settings' => ['key_size' => 256],
      'key_provider' => 'config',
      'key_provider_settings' => [
        'key_value' => base64_encode(random_bytes(DefuseKey::KEY_BYTE_SIZE)),
        'base64_encoded' => TRUE,
      ],
    ]);
    $key->save();

    $profile = EncryptionProfile::create([
      'id' => 'real_aes_test_profile',
      'label' => 'Real AES test profile',
      'encryption_method' => 'real_aes',
      'encryption_key' => $key->id(),
    ]);
    $profile->save();

    $storage = $this->container
      ->get('entity_type.manager')
      ->getStorage('encryption_profile');
    $storage->resetCache();

    $profile = $storage->load('real_aes_test_profile');
    $this->assertNotNull($profile);

    $plaintext = 'Sensitive data';
    $service = $this->container->get('encryption');
    $ciphertext = $service->encrypt($plaintext, $profile);

    $this->assertNotSame($plaintext, $ciphertext);
    $this->assertSame($plaintext, $service->decrypt($ciphertext, $profile));
  }

}
