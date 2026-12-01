<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * One guided-setup step of a school (§30.3). Tenant data: lives only in the school's own database.
 *
 * @property string $id
 * @property string $key
 * @property int $position
 * @property string $status
 * @property CarbonImmutable|null $completed_at
 * @property string|null $completed_by_ref
 */
final class SetupChecklistItem extends TenantModel
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    protected $table = 'setup_checklist_items';

    protected $fillable = ['key', 'position', 'status', 'completed_at', 'completed_by_ref'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'completed_at' => 'immutable_datetime'];
    }
}
