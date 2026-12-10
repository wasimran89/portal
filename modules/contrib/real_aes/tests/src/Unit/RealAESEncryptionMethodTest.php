<?php

declare(strict_types=1);

namespace Drupal\Tests\real_aes\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Defuse\Crypto\Core;
use Defuse\Crypto\Key;
use Drupal\encrypt\Exception\EncryptException;
use Drupal\real_aes\Plugin\EncryptionMethod\RealAESEncryptionMethod;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the RealAESEncryptionMethod plugin.
 *
 * @coversDefaultClass \Drupal\real_aes\Plugin\EncryptionMethod\RealAESEncryptionMethod
 */
#[Group('real_aes')]
class RealAESEncryptionMethodTest extends UnitTestCase {

  /**
   * The encryption method plugin under test.
   *
   * @var \Drupal\real_aes\Plugin\EncryptionMethod\RealAESEncryptionMethod
   */
  protected RealAESEncryptionMethod $plugin;

  /**
   * A valid 256-bit key for use in tests.
   *
   * @var string
   */
  protected string $key;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->plugin = new RealAESEncryptionMethod([], 'real_aes', [
      'id' => 'real_aes',
      'title' => 'Real AES',
      'description' => 'Test',
      'key_type' => ['encryption'],
      'can_decrypt' => TRUE,
    ]);
    $this->plugin->setStringTranslation($this->getStringTranslationStub());

    // Generate a valid 256-bit (32 byte) key.
    $this->key = random_bytes(Key::KEY_BYTE_SIZE);
  }

  /**
   * Tests that checkDependencies returns empty when library is installed.
   *
   * @covers ::checkDependencies
   */
  public function testCheckDependenciesReturnsEmpty(): void {
    $this->assertSame([], $this->plugin->checkDependencies());
  }

  /**
   * Tests that two encryptions of the same plaintext produce different output.
   *
   * This verifies IV randomization.
   *
   * @covers ::encrypt
   */
  public function testEncryptProducesUniqueOutput(): void {
    $plaintext = 'Same plaintext for both calls';
    $ciphertext1 = $this->plugin->encrypt($plaintext, $this->key);
    $ciphertext2 = $this->plugin->encrypt($plaintext, $this->key);
    $this->assertNotEquals($ciphertext1, $ciphertext2);
  }

  /**
   * Tests that encrypt throws EncryptException on an invalid key.
   *
   * @covers ::encrypt
   */
  public function testEncryptThrowsEncryptExceptionOnInvalidKey(): void {
    $this->expectException(EncryptException::class);
    $this->plugin->encrypt('plaintext', 'short-invalid-key');
  }

  /**
   * Tests round-trip: decrypt(encrypt(text, key), key) === text.
   *
   * @covers ::decrypt
   */
  public function testDecryptReturnsOriginalPlaintext(): void {
    $plaintext = 'Sensitive patient data';
    $ciphertext = $this->plugin->encrypt($plaintext, $this->key);
    $decrypted = $this->plugin->decrypt($ciphertext, $this->key);
    $this->assertSame($plaintext, $decrypted);
  }

  /**
   * Tests that decrypt throws on tampered ciphertext.
   *
   * @covers ::decrypt
   */
  public function testDecryptThrowsOnTamperedCiphertext(): void {
    $ciphertext = $this->plugin->encrypt('plaintext', $this->key);

    // The Defuse ciphertext is hex-encoded with the layout:
    // header + salt + IV + body + HMAC. Decode to raw bytes and flip a byte
    // in the body (the first byte after the IV) so the tampered value is
    // still valid hex. This ensures decryption fails at HMAC verification
    // (tamper detection) rather than at hex decoding.
    $raw = hex2bin($ciphertext);
    $bodyOffset = Core::HEADER_VERSION_SIZE + Core::SALT_BYTE_SIZE + Core::BLOCK_BYTE_SIZE;
    $raw[$bodyOffset] = $raw[$bodyOffset] ^ "\xFF";
    $tampered = bin2hex($raw);

    $this->expectException(EncryptException::class);
    $this->plugin->decrypt($tampered, $this->key);
  }

  /**
   * Tests that decrypt throws when using a different key.
   *
   * @covers ::decrypt
   */
  public function testDecryptThrowsOnWrongKey(): void {
    $ciphertext = $this->plugin->encrypt('plaintext', $this->key);
    $wrongKey = random_bytes(Key::KEY_BYTE_SIZE);

    $this->expectException(EncryptException::class);
    $this->plugin->decrypt($ciphertext, $wrongKey);
  }

  /**
   * Tests that decrypt throws on garbage input.
   *
   * @covers ::decrypt
   */
  public function testDecryptThrowsOnInvalidInput(): void {
    $this->expectException(EncryptException::class);
    $this->plugin->decrypt('not-a-valid-ciphertext', $this->key);
  }

  /**
   * Tests round-trip encryption with various input types.
   *
   * @param string $plaintext
   *   The plaintext to encrypt and decrypt.
   *
   * @covers ::encrypt
   * @covers ::decrypt
   */
  #[DataProvider('variousInputsProvider')]
  public function testRoundTripWithVariousInputs(string $plaintext): void {
    $ciphertext = $this->plugin->encrypt($plaintext, $this->key);
    $decrypted = $this->plugin->decrypt($ciphertext, $this->key);
    $this->assertSame($plaintext, $decrypted);
  }

  /**
   * Data provider for testRoundTripWithVariousInputs.
   *
   * @return array<string, array{string}>
   *   Test cases with various input types.
   */
  public static function variousInputsProvider(): array {
    return [
      'empty string' => [''],
      'unicode' => ['Ünïcödé テスト 中文 🔐'],
      'long text' => [str_repeat('A long repeated sentence. ', 1000)],
      'binary-like content' => ["\x00\x01\x02\xFF\xFE\xFD"],
      'newlines and tabs' => ["line1\nline2\ttab"],
      'single character' => ['x'],
    ];
  }

}
