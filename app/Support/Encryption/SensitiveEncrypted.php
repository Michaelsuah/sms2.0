<?php

declare(strict_types=1);

namespace App\Support\Encryption;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast for sensitive string fields: MFA/TOTP secrets, identity document numbers, payment details (SEC-01).
 * Store in a TEXT column. Column names matching config('alt.encryption.sensitive_column_patterns') must use
 * this cast (or SensitiveEncryptedArray) — enforced by tests/Arch/SensitiveFieldsTest.php.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class SensitiveEncrypted implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(FieldEncrypter::class)->decrypt((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(FieldEncrypter::class)->encrypt((string) $value);
    }
}
