<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use InvalidArgumentException;

/**
 * The permanent key of a school (tenant). It prefixes storage paths, is bound into signed URLs and is recorded
 * on audit events (ADR 0006, §9.4). Prompt 05 issues keys from the tenant registry.
 */
final readonly class TenantKey implements \Stringable
{
    public function __construct(public string $value)
    {
        // Lower-case letters, digits and hyphens: safe as a path segment and a URL parameter. "central" is reserved
        // for the platform's own files so a tenant path can never collide with a central one.
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/', $value) !== 1 || $value === 'central') {
            throw new InvalidArgumentException('Invalid tenant key.');
        }
    }

    public static function tryFrom(string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function equals(?self $other): bool
    {
        return $other !== null && $other->value === $this->value;
    }
}
