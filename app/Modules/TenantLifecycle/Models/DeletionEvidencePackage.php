<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * EV-01 / Q-134 (AfroLandTech, 3 December 2026): the permanent, immutable deletion evidence package of one executed
 * deletion, stored centrally so it survives the school database. Written in the same transaction that marks the school
 * Deleted; no package, no deletion. Append-only (also database triggers).
 *
 * @property string $id
 * @property string $deletion_request_id
 * @property string $tenant_id
 * @property string $school_code
 * @property int $format_version
 * @property string $document canonical JSON text, exactly as hashed (never re-encoded, so the hash stays verifiable)
 * @property string $sha256
 * @property CarbonImmutable $recorded_at
 */
final class DeletionEvidencePackage extends CentralModel
{
    use AppendOnly;

    protected $table = 'deletion_evidence_packages';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['format_version' => 'integer', 'recorded_at' => 'immutable_datetime'];
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        return (array) json_decode($this->document, true, 512, JSON_THROW_ON_ERROR);
    }
}
