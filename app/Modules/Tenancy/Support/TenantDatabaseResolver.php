<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\CrossTenant\CrossTenantService;
use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Exceptions\TenantNotResolved;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabase;
use App\Modules\Tenancy\Models\TenantStatus;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\DatabaseManager;
use LogicException;

/**
 * The Tenant Database Resolver (TEN-03, TEN-10, IR-01, §9.1, §9.3, §9.4, §18.1, ADR 0008).
 *
 * - Points the "tenant" connection at exactly one school's database, using that school's own MySQL user from the
 *   registry, then purges and reconnects. Moving a school to another host is a registry change (§9.7).
 * - Fails closed: unknown school → 404; a status or database state the purpose does not allow → 403; never a
 *   fallback database. When nothing is resolved the connection has no host, database or credentials at all.
 * - Never switches from one school to another while one is active. The only exception is the four allow-listed
 *   cross-tenant services, through CrossTenantGateway, one school at a time (TEN-11). Any other attempt is
 *   refused and logged as a security event (SEC-04).
 * - Every statement on the connection first checks that the context still names the school the connection was
 *   opened for, and that a time-limited (support) context has not expired.
 */
final class TenantDatabaseResolver
{
    public const CONNECTION = 'tenant';

    /** @var array<string, mixed> The connection as configured, with no school in it. */
    private array $blank;

    public function __construct(
        private readonly Container $container,
        private readonly DatabaseManager $db,
        private readonly Config $config,
        private readonly SecurityEvents $security,
    ) {
        $this->blank = (array) $this->config->get('database.connections.'.self::CONNECTION);
    }

    /**
     * Resolves $tenant for $purpose. Refuses if another school is already active.
     */
    public function activate(Tenant $tenant, ResolutionPurpose $purpose, ?CarbonImmutable $expiresAt = null): ActiveTenant
    {
        $current = $this->context()->raw();

        if ($current !== null && $current->tenantId !== $tenant->id) {
            $this->security->crossTenantDenied('switch', ['from' => $current->key->value, 'to' => $tenant->key, 'purpose' => $purpose->value]);

            throw new CrossTenantAccessDenied('Another school is already resolved in this context.');
        }

        return $this->open($tenant, $purpose, $expiresAt, $purpose->allowsTenant(...));
    }

    /** Clears the context and the connection: afterwards no school database is reachable. */
    public function deactivate(): void
    {
        $this->context()->set(null);
        $this->config->set('database.connections.'.self::CONNECTION, $this->blank);
        $this->db->purge(self::CONNECTION);
    }

    /**
     * Runs $work with $tenant resolved, then restores what was there before. Re-entering the same school is a
     * no-op; entering a different school while one is active is refused (see activate()).
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(Tenant $tenant, ResolutionPurpose $purpose, Closure $work): mixed
    {
        $current = $this->context()->raw();

        if ($current !== null && $current->tenantId === $tenant->id) {
            return $work();
        }

        $this->activate($tenant, $purpose);

        try {
            return $work();
        } finally {
            $this->deactivate();
        }
    }

    /**
     * @internal Only CrossTenantGateway may call this (enforced by tests/Arch/CrossTenantGatewayTest.php).
     *
     * Opens $tenant for one allow-listed service, even when another school is active, and restores the previous
     * school afterwards. One school at a time; the gateway audits every call.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function runForCrossTenantService(CrossTenantService $service, Tenant $tenant, Closure $work): mixed
    {
        $previous = $this->context()->raw();

        if ($previous?->purpose === ResolutionPurpose::CrossTenantService) {
            throw new LogicException('Cross-tenant services open one school at a time; they cannot be nested.');
        }

        $this->open($tenant, ResolutionPurpose::CrossTenantService, null, $service->allowsTenant(...));

        try {
            return $work();
        } finally {
            $this->deactivate();

            if ($previous !== null) {
                $this->reopen($previous);
            }
        }
    }

    /** @param Closure(TenantStatus): bool $statusGate */
    private function open(Tenant $tenant, ResolutionPurpose $purpose, ?CarbonImmutable $expiresAt, Closure $statusGate): ActiveTenant
    {
        // Always re-read the registry: the status or the database host may have changed since $tenant was loaded.
        $fresh = Tenant::query()->with('database')->find($tenant->id) ?? throw new TenantNotResolved;
        $database = $fresh->database ?? throw new TenantNotResolved;

        if (! $statusGate($fresh->status)) {
            throw new TenantAccessDenied;
        }

        if (! $purpose->allowsDatabase($database->status)) {
            throw new TenantAccessDenied('This school\'s database is not available now.');
        }

        $active = ActiveTenant::of($fresh, $database->database, $purpose, $expiresAt);
        $this->connect($database, $active);
        $this->context()->set($active);

        return $active;
    }

    private function reopen(ActiveTenant $previous): void
    {
        $tenant = Tenant::query()->with('database')->find($previous->tenantId);

        if ($tenant === null || $tenant->database === null) {
            throw new TenantNotResolved;
        }

        $database = $tenant->database;
        $this->connect($database, $previous);
        $this->context()->set($previous);
    }

    private function connect(TenantDatabase $database, ActiveTenant $active): void
    {
        $this->config->set('database.connections.'.self::CONNECTION, array_merge($this->blank, [
            'host' => $database->host,
            'port' => $database->port,
            'database' => $database->database,
            'username' => $database->username,
            'password' => $database->password,
        ]));
        $this->db->purge(self::CONNECTION);

        $connection = $this->db->connection(self::CONNECTION);

        // Defence in depth: a statement only runs while the context still names this school and has not expired.
        // The context is looked up on every statement, never captured, so a reset context (a new request or job)
        // can never inherit a connection left open by an earlier one.
        $connection->beforeExecuting(function () use ($active) {
            $now = $this->context()->active();

            if ($now === null || $now->tenantId !== $active->tenantId || $now->database !== $active->database) {
                throw new CrossTenantAccessDenied('The tenant connection no longer matches the resolved school.');
            }
        });
    }

    private function context(): TenantContext
    {
        return $this->container->make(TenantContext::class);
    }
}
