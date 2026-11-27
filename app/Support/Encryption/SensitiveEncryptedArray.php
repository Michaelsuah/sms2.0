<?php

declare(strict_types=1);

namespace App\Support\Encryption;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast for sensitive structured fields, for example MFA recovery codes or payment details (SEC-01).
 *
 * @implements CastsAttributes<array<array-key, mixed>|null, array<array-key, mixed>|null>
 */
final class SensitiveEncryptedArray implements CastsAttributes
{
    /** @return array<array-key, mixed>|null */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }

        return (array) json_decode(app(FieldEncrypter::class)->decrypt((string) $value), true, 512, JSON_THROW_ON_ERROR);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(FieldEncrypter::class)->encrypt(json_encode($value, JSON_THROW_ON_ERROR));
    }
}
