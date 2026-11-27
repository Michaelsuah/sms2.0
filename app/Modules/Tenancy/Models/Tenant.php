<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Support\Database\CentralModel;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A school in the tenant registry (TEN-02, §9.3). $id is the internal tenant_id: it is never rendered to school or
 * public users (§8.5); the school code is the public identifier (Prompts 10/12).
 *
 * @property string $id
 * @property string $key
 * @property string|null $school_code
 * @property TenantStatus $status
 * @property string|null $plan_ref
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read TenantDatabase|null $database
 */
final class Tenant extends CentralModel
{
    protected $table = 'tenants';

    /** Only the platform layer ever sees the registry, and even there the internal id stays out of output. */
    protected $hidden = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasOne<TenantDatabase, $this> */
    public function database(): HasOne
    {
        return $this->hasOne(TenantDatabase::class, 'tenant_id');
    }

    public function tenantKey(): TenantKey
    {
        return new TenantKey($this->key);
    }

    public static function findByKey(string $key): ?self
    {
        return self::query()->where('key', $key)->first();
    }
}
