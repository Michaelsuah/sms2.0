<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Modules\Identity\Models\CentralUser;
use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One decision on a deletion request (§9.10.8, D-21). Append-only (also database triggers).
 *
 * @property string $id
 * @property string $deletion_request_id
 * @property string $approver_id
 * @property string $capacity super_administrator | deletion_approver
 * @property string $decision approved | rejected
 * @property string $reason
 * @property CarbonImmutable $decided_at
 * @property-read CentralUser $approver
 */
final class DeletionApproval extends CentralModel
{
    use AppendOnly;

    public const SUPER_ADMINISTRATOR = 'super_administrator';

    public const DELETION_APPROVER = 'deletion_approver';

    protected $table = 'deletion_approvals';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<CentralUser, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'approver_id');
    }
}
