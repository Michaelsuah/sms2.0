<?php

declare(strict_types=1);

namespace App\Support\Encryption;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Encrypter for sensitive fields (ADR 0006, §18.5 "encryption … for sensitive fields (identity documents, payment
 * details, MFA secrets)" and "key management", SEC-01).
 *
 * Uses its own key (ALT_FIELD_ENCRYPTION_KEY), separate from APP_KEY, so a leaked session/cookie key does not
 * expose these fields and the two can be rotated independently. The key is never in the repository and never in
 * a backup (backups exclude the environment, Prompt 11). Previous keys are accepted for decryption during a
 * rotation; Prompt 38 adds the scheduled re-encryption. Without a key the encrypter refuses to work (fail closed).
 */
final class FieldEncrypter
{
    private ?Encrypter $encrypter = null;

    /**
     * @param  list<string>  $previousKeys
     */
    public function __construct(
        private readonly ?string $key,
        private readonly array $previousKeys = [],
        private readonly string $cipher = 'AES-256-GCM',
    ) {}

    public function encrypt(string $value): string
    {
        return $this->encrypter()->encryptString($value);
    }

    public function decrypt(string $payload): string
    {
        return $this->encrypter()->decryptString($payload);
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter !== null) {
            return $this->encrypter;
        }
        if ($this->key === null || $this->key === '') {
            throw new RuntimeException('The sensitive-field encryption key is not configured (ALT_FIELD_ENCRYPTION_KEY). Run make init locally.');
        }

        $key = self::parse($this->key);
        if (hash_equals($key, self::parse((string) config('app.key')))) {
            throw new RuntimeException('The sensitive-field key must differ from APP_KEY.');
        }

        $this->encrypter = new Encrypter($key, $this->cipher);
        $this->encrypter->previousKeys(array_map(self::parse(...), $this->previousKeys));

        return $this->encrypter;
    }

    private static function parse(string $key): string
    {
        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
    }
}
