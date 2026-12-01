<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

/**
 * What a request or job wants to do with a feature (§8.7.3, §8.7.4 Table 12).
 *   View, Print, Export   allowed in Active and Read-only;
 *   Write                 a new transaction: Active only;
 *   ArchiveExport         "authorized export on request" of preserved records: also in Inactive (§8.7.4). Used only by
 *                         the export-on-request flow (Prompt 13), never by module screens.
 */
enum FeatureAction: string
{
    case View = 'view';
    case Print = 'print';
    case Export = 'export';
    case Write = 'write';
    case ArchiveExport = 'archive_export';

    /** Accepts the policy vocabulary ("view", "write", ...) and the middleware modes ("read" = view). */
    public static function fromName(string $name): self
    {
        return $name === 'read' ? self::View : (self::tryFrom($name) ?? self::Write);
    }
}
