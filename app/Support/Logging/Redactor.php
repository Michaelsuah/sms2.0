<?php

declare(strict_types=1);

namespace App\Support\Logging;

/**
 * Replaces the values of personal and secret keys with "[REDACTED]" (ADR 0006, §24 privacy, SEC-10).
 * Used for log context and for audit before/after snapshots. Keys come from config('alt.logging.redact_keys').
 */
final class Redactor
{
    public const MASK = '[REDACTED]';

    /** @var array<string, true> */
    private array $keys;

    /**
     * @param  list<string>  $keys
     */
    public function __construct(array $keys)
    {
        $this->keys = array_fill_keys(array_map(fn (string $key) => $this->normalise($key), $keys), true);
    }

    public function isSensitive(string|int $key): bool
    {
        return is_string($key) && isset($this->keys[$this->normalise($key)]);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redact(array $data, int $depth = 0): array
    {
        foreach ($data as $key => $value) {
            if ($this->isSensitive($key)) {
                $data[$key] = self::MASK;
            } elseif (is_array($value)) {
                // Deeply nested input is cut off rather than walked forever.
                $data[$key] = $depth >= 8 ? self::MASK : $this->redact($value, $depth + 1);
            } elseif (is_object($value) && ! $value instanceof \Stringable) {
                $data[$key] = $depth >= 8 ? self::MASK : $this->redact(get_object_vars($value), $depth + 1);
            }
        }

        return $data;
    }

    private function normalise(string $key): string
    {
        return strtolower(str_replace(['-', ' '], '_', $key));
    }
}
