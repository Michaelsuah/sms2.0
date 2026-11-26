<?php

declare(strict_types=1);

namespace App\Support\Files;

use App\Support\Tenancy\TenantKey;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Path convention (ADR 0006): {tenant|central}/{module}/{yyyy}/{mm}/{ulid}.{ext}
 * The first segment is the tenant key for school files and the literal "central" for platform files, so a path
 * always says whose file it is. No personal data is ever part of a path (SEC-10).
 */
final class StoragePath
{
    public const CENTRAL = 'central';

    public static function for(?TenantKey $tenant, string $module, string $extension, string $ulid, DateTimeInterface $at): string
    {
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $module) !== 1) {
            throw new InvalidArgumentException('A module key is lower-case letters, digits and hyphens.');
        }
        if (preg_match('/^[a-z0-9]{1,10}$/', $extension) !== 1) {
            throw new InvalidArgumentException('A file extension is 1 to 10 lower-case letters or digits.');
        }
        if (preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $ulid) !== 1) {
            throw new InvalidArgumentException('A file ID is a ULID.');
        }

        $scope = $tenant->value ?? self::CENTRAL;

        return sprintf('%s/%s/%s/%s/%s.%s', $scope, $module, $at->format('Y'), $at->format('m'), $ulid, $extension);
    }
}
