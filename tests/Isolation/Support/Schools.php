<?php

declare(strict_types=1);

namespace Tests\Isolation\Support;

use App\Modules\Tenancy\Actions\RegisterTenant;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Tenancy\IsoRecord;

/**
 * Builds real, provisioned test schools for the isolation suite (TEN-06): each gets its own database and MySQL user
 * through the production provisioning path, plus an iso_records table holding one record.
 */
final class Schools
{
    /** @return array{0: Tenant, 1: IsoRecord} */
    public static function provision(string $label): array
    {
        $key = 'iso-'.$label.'-'.substr(bin2hex(random_bytes(4)), 0, 7);
        $tenant = app(RegisterTenant::class)($key);
        app(TenantProvisioner::class)->provision($tenant);

        $record = self::in($tenant, function () use ($label) {
            Schema::connection('tenant')->create('iso_records', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->string('label');
                $table->timestamps();
            });

            return IsoRecord::query()->create(['label' => "record of {$label}"]);
        });

        return [$tenant->refresh(), $record];
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public static function in(Tenant $tenant, \Closure $work, ResolutionPurpose $purpose = ResolutionPurpose::Provisioning): mixed
    {
        return app(TenantDatabaseResolver::class)->run($tenant, $purpose, $work);
    }

    public static function label(Tenant $tenant, string $id): ?string
    {
        return self::in($tenant, fn () => IsoRecord::query()->find($id)?->label);
    }
}
