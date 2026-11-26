<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Contracts\Support\Arrayable;

/**
 * Replaces the values of personal and secret keys with "[REDACTED]" (ADR 0006, §24 privacy, SEC-10).
 *
 * A key is sensitive when its normalised name (snake_case, lower case) is in the exact list, or contains one of
 * the stems (for example "token" catches access_token, "phone" catches guardian_phone and phoneNumber).
 * Objects are never passed through as they are: models, collections and other Arrayable or JsonSerializable values
 * become arrays and are redacted too. Throwables are left to the exception formatter.
 */
final class Redactor
{
    public const MASK = '[REDACTED]';

    private const MAX_DEPTH = 8;

    /** @var array<string, true> */
    private array $keys;

    /**
     * @param  list<string>  $keys  exact key names
     * @param  list<string>  $stems  substrings that make any key containing them sensitive
     * @param  list<string>  $suffixes  endings that make a key sensitive (for example "_name")
     */
    public function __construct(array $keys, private readonly array $stems = [], private readonly array $suffixes = [])
    {
        $this->keys = array_fill_keys(array_map(fn (string $key) => $this->normalise($key), $keys), true);
    }

    public function isSensitive(string|int $key): bool
    {
        if (! is_string($key)) {
            return false;
        }

        $name = $this->normalise($key);

        if (isset($this->keys[$name])) {
            return true;
        }
        foreach ($this->stems as $stem) {
            if (str_contains($name, $stem)) {
                return true;
            }
        }
        foreach ($this->suffixes as $suffix) {
            if (str_ends_with($name, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redact(array $data, int $depth = 0): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = $this->isSensitive($key) ? self::MASK : $this->redactValue($value, $depth);
        }

        return $data;
    }

    private function redactValue(mixed $value, int $depth): mixed
    {
        if ($value instanceof \Throwable || is_scalar($value) || $value === null) {
            return $value;
        }
        // Deeply nested input is cut off rather than walked forever.
        if ($depth >= self::MAX_DEPTH) {
            return self::MASK;
        }
        if (is_array($value)) {
            return $this->redact($value, $depth + 1);
        }
        if ($value instanceof Arrayable) {
            return $this->redact((array) $value->toArray(), $depth + 1);
        }
        if ($value instanceof \JsonSerializable) {
            $serialised = $value->jsonSerialize();

            return is_array($serialised) ? $this->redact($serialised, $depth + 1) : $this->redactValue($serialised, $depth + 1);
        }
        if ($value instanceof \DateTimeInterface || $value instanceof \UnitEnum) {
            return $value;
        }
        if (is_object($value)) {
            // Any other object (including a Stringable DTO): only its public properties, redacted.
            return ['object' => $value::class] + $this->redact(get_object_vars($value), $depth + 1);
        }

        return self::MASK;
    }

    private function normalise(string $key): string
    {
        // camelCase → snake_case, then lower case; "-", " " and repeated "_" collapse to one "_".
        $snake = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key);

        return trim((string) preg_replace('/[-\s_]+/', '_', strtolower($snake)), '_');
    }
}
