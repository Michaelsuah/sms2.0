<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How the resolver reaches one school's database (TEN-02, TEN-10, IR-01, §9.3). Credentials are managed by the
 * platform layer only and are never exposed: the password is encrypted at rest, hidden from arrays and JSON, and
 * masked by every log and audit redactor ("password" stem).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $host
 * @property int $port
 * @property string $database
 * @property string $username
 * @property string $password
 * @property TenantDatabaseStatus $status
 * @property string|null $schema_version
 * @property CarbonImmutable|null $migrated_at
 * @property string|null $provisioning_step
 * @property string|null $last_error
 * @property-read Tenant $tenant
 */
final class TenantDatabase extends CentralModel
{
    protected $table = 'tenant_databases';

    protected $hidden = ['password', 'username', 'tenant_id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'port' => 'integer',
            'status' => TenantDatabaseStatus::class,
            'migrated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** Never let credentials reach var_dump, dd() or an exception renderer through this object. */
    public function __debugInfo(): array
    {
        return ['id' => $this->id ?? null, 'database' => $this->database ?? null, 'status' => $this->status ?? null];
    }
}
