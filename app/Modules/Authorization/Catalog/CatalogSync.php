<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Catalog;

use App\Modules\Authorization\Models\CentralPermission;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Writes the platform-defined catalogs into the databases (Prompt 07 task 1–2, ADR 0010). Idempotent:
 *
 * - Every catalog key is inserted or updated (description, feature key, flags, catalog version).
 * - A key no longer in the catalog is RETIRED (retired_at), never deleted: it is no longer granted or honoured.
 * - A missing template role is created with its template permissions. An existing template role is never changed:
 *   schools configure their own roles (§16), and a catalog update must not silently re-grant what a school removed.
 *
 * Central: run by the `authorization:sync` command (deployment) and by the central seeder. School: registered in
 * config('alt.tenancy.seeders'), so every new school gets the catalog and templates at provisioning (Prompt 05 hook);
 * `authorization:sync --tenants` brings existing schools to the current catalog version.
 */
final class CatalogSync
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    /** Seeder entry point for the provisioning hook: runs inside the resolved school. */
    public function run(): void
    {
        $this->syncSchool();
    }

    public function syncCentral(): void
    {
        DB::connection('central')->transaction(function () {
            foreach ([AuditDomain::Platform, AuditDomain::Governance] as $domain) {
                $this->upsert($domain, fn (array $where) => CentralPermission::query()->where('domain', $domain->value)->where($where));

                foreach (RoleTemplates::forDomain($domain) as $key => $template) {
                    if (CentralRole::query()->where('key', $key)->exists()) {
                        continue;
                    }

                    $role = new CentralRole;
                    $role->forceFill(['key' => $key, 'domain' => $domain->value, 'name' => $template['name'], 'admin_level' => $template['admin_level'], 'is_template' => true])->save();
                    $role->permissions()->attach(CentralPermission::query()->where('domain', $domain->value)->whereIn('key', $template['permissions'])->pluck('id')->all());
                }
            }
        });

        $this->audit->record('authorization.catalog_synced', AuditSubject::of('permission_catalog', 'central'), after: ['version' => PermissionCatalog::VERSION], domain: AuditDomain::Platform);
    }

    public function syncSchool(): void
    {
        if ($this->context->tenantId() === null) {
            throw new LogicException('The school catalog is written only inside a resolved school.');
        }

        DB::connection('tenant')->transaction(function () {
            $this->upsert(AuditDomain::School, fn (array $where) => Permission::query()->where($where));

            foreach (RoleTemplates::forDomain(AuditDomain::School) as $key => $template) {
                if (Role::query()->where('key', $key)->exists()) {
                    continue;
                }

                $permissions = Permission::query()->whereIn('key', $template['permissions'])->get();
                $role = new Role;
                $role->forceFill([
                    'key' => $key, 'name' => $template['name'], 'admin_level' => $template['admin_level'], 'is_template' => true,
                    'requires_mfa' => $permissions->contains(fn (Permission $p) => $p->requires_mfa),
                ])->save();
                $role->permissions()->attach($permissions->pluck('id')->all());
            }
        });

        $this->audit->record('authorization.catalog_synced', AuditSubject::of('permission_catalog', 'school'), after: ['version' => PermissionCatalog::VERSION], domain: AuditDomain::School);
    }

    /** @param \Closure(array<string, mixed>): (Builder<CentralPermission>|Builder<Permission>) $query */
    private function upsert(AuditDomain $domain, \Closure $query): void
    {
        $now = CarbonImmutable::now('UTC');
        $keys = [];

        foreach (PermissionCatalog::forDomain($domain) as $definition) {
            $keys[] = $definition->key;
            $row = $query(['key' => $definition->key])->first() ?? ($domain === AuditDomain::School ? new Permission : new CentralPermission);
            $attributes = [
                'key' => $definition->key, 'feature_key' => $definition->featureKey, 'description' => $definition->description,
                'requires_mfa' => $definition->requiresMfa, 'segregated' => $definition->segregated,
                'catalog_version' => PermissionCatalog::VERSION, 'retired_at' => null,
            ];

            if ($row instanceof CentralPermission) {
                $attributes['domain'] = $domain->value;
            }

            $row->forceFill($attributes)->save();
        }

        $query([])->whereNotIn('key', $keys)->whereNull('retired_at')->update(['retired_at' => $now, 'updated_at' => $now]);
    }
}
