<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Events\TenantProvisioningStep;
use App\Modules\Tenancy\Exceptions\TenantProvisioningFailed;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabase;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Provisions one school's dedicated database (TEN-04, IR-01, §9.3, §9.4, §9.9, ADR 0008).
 *
 * Steps: registry → database → user → grants → migrations → seeders → ready. Each step is idempotent and the
 * registry records the step reached, so running it again after a failure resumes safely, and running it on a
 * ready school changes nothing. A failure keeps the school in "provisioning", stores a sanitized error, writes a
 * critical log line (the alert hook for Prompt 39 monitoring) and a platform audit entry.
 *
 * The database and the school's own MySQL user are created with the separate provisioning account. The school
 * user gets privileges on its own schema only. Migrations and seeders then run as that school user.
 */
final class TenantProvisioner
{
    public const STEPS = ['registry', 'database', 'user', 'grants', 'migrations', 'seeders', 'ready'];

    public function __construct(
        private readonly TenantMigrator $migrator,
        private readonly TenantDatabaseResolver $resolver,
        private readonly AuditLogger $audit,
        private readonly Container $container,
    ) {}

    public function provision(Tenant $tenant): TenantDatabase
    {
        // Decision D5-2 (Q-099): the provisioning account is used only by the queue worker or the CLI, never by a
        // web request (PHP-FPM), so a web-tier compromise cannot use it. Production keeps its password out of the
        // web tier's environment altogether (runbook, Prompt 43).
        if (! app()->runningInConsole()) {
            throw new LogicException('Provisioning runs only on the queue worker or the CLI, never in a web request (decision D5-2).');
        }

        return Cache::lock('tenancy:provision:'.$tenant->id, 900)->block(30, function () use ($tenant) {
            $database = $tenant->database()->first();

            if ($database?->status === TenantDatabaseStatus::Ready) {
                return $database;
            }

            $step = 'registry';

            try {
                $this->step($tenant, $step);
                $database ??= $this->register($tenant);

                foreach (['database', 'user', 'grants', 'migrations', 'seeders'] as $step) {
                    $this->step($tenant, $step);
                    $this->{'run'.ucfirst($step)}($tenant, $database);
                    $database->forceFill(['provisioning_step' => $step])->save();
                }

                $step = 'ready';
                $this->step($tenant, $step);
                $database->forceFill(['status' => TenantDatabaseStatus::Ready, 'provisioning_step' => null, 'last_error' => null])->save();
            } catch (Throwable $e) {
                $this->recordFailure($tenant, $database, $step, $e);

                throw new TenantProvisioningFailed($tenant->key, $step, $e);
            }

            $this->audit->record('tenant.provisioned', $tenant, after: ['database' => $database->database, 'schema_version' => $database->schema_version], domain: AuditDomain::Platform, tenant: $tenant->tenantKey());

            return $database;
        });
    }

    /**
     * True when a schema with this school's database name already exists (Prompt 12: provisioning never adopts an
     * existing schema). Asked as the provisioning account: information_schema lists only schemas the asker can see.
     */
    public function schemaExists(Tenant $tenant): bool
    {
        return $this->provisioner()->table('information_schema.SCHEMATA')->where('SCHEMA_NAME', self::databaseName($tenant))->exists();
    }

    /** The school database name: alt_tenant_ + key with hyphens as underscores (keys never contain "_"). */
    public static function databaseName(Tenant $tenant): string
    {
        return config('alt.tenancy.database_prefix').str_replace('-', '_', $tenant->key);
    }

    /** The school's own MySQL user: derived from the internal id, 32 characters at most (MySQL limit). */
    public static function username(Tenant $tenant): string
    {
        return config('alt.tenancy.user_prefix').strtolower($tenant->id);
    }

    private function register(Tenant $tenant): TenantDatabase
    {
        $database = new TenantDatabase;
        $database->forceFill([
            'tenant_id' => $tenant->id,
            'host' => (string) config('alt.tenancy.default_host'),
            'port' => (int) config('alt.tenancy.default_port'),
            'database' => self::databaseName($tenant),
            'username' => self::username($tenant),
            'password' => Str::password(40, symbols: false),
            'status' => TenantDatabaseStatus::Provisioning,
            'provisioning_step' => 'registry',
        ])->save();

        return $database;
    }

    private function runDatabase(Tenant $tenant, TenantDatabase $database): void
    {
        $this->provisioner()->statement('CREATE DATABASE IF NOT EXISTS '.$this->identifier($database).' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    /**
     * Creates the school's MySQL user. MySQL cannot bind a password in CREATE/ALTER USER, so the password is part of
     * the SQL text. That text must never leave this method (security review S-1): query events are switched off for
     * the two statements (no listener, debug tool or query log sees them), and a failure is rethrown as a new
     * exception that carries only the SQLSTATE, never the original exception, its message or its SQL.
     */
    private function runUser(Tenant $tenant, TenantDatabase $database): void
    {
        $connection = $this->provisioner();
        $account = $this->account($database);
        $events = $connection->getEventDispatcher();
        $logging = $connection->logging();

        try {
            $connection->unsetEventDispatcher();
            $connection->disableQueryLog();
            $password = $connection->getPdo()->quote($database->password);
            $connection->statement("CREATE USER IF NOT EXISTS {$account} IDENTIFIED BY {$password}");
            // A resumed run may find the user created by an earlier attempt: make its password match the registry.
            $connection->statement("ALTER USER {$account} IDENTIFIED BY {$password}");
        } catch (Throwable $e) {
            $state = $e instanceof \PDOException ? (string) $e->getCode() : 'n/a';

            throw new RuntimeException("Creating the school database user failed (SQLSTATE {$state}). Details withheld because the statement contains a credential.");
        } finally {
            if ($events !== null) {
                $connection->setEventDispatcher($events);
            }
            if ($logging) {
                $connection->enableQueryLog();
            }
        }
    }

    private function runGrants(Tenant $tenant, TenantDatabase $database): void
    {
        // "_" is a wildcard in GRANT database names: escape it so the grant covers this one schema and no other.
        $schema = '`'.str_replace('_', '\_', $database->database).'`';
        $this->provisioner()->statement("GRANT ALL PRIVILEGES ON {$schema}.* TO {$this->account($database)}");
    }

    private function runMigrations(Tenant $tenant, TenantDatabase $database): void
    {
        $this->migrator->migrate($tenant, ResolutionPurpose::Provisioning);
        $database->refresh();
    }

    /** The default seeders hook: roles and permissions (Prompt 07) and academic defaults (Prompt 15) register here. */
    private function runSeeders(Tenant $tenant, TenantDatabase $database): void
    {
        $seeders = (array) config('alt.tenancy.seeders');

        if ($seeders === []) {
            return;
        }

        $this->resolver->run($tenant, ResolutionPurpose::Provisioning, function () use ($seeders) {
            foreach ($seeders as $class) {
                $this->container->call([$this->container->make($class), 'run']);
            }
        });
    }

    private function step(Tenant $tenant, string $step): void
    {
        Event::dispatch(new TenantProvisioningStep($tenant->key, $step));
    }

    /** Also used by ProvisionTenantDatabase::failed() when the worker kills the job before the action can record it. */
    public function recordFailure(Tenant $tenant, ?TenantDatabase $database, string $step, Throwable $e): void
    {
        if ($database !== null) {
            // Redact first, then shorten, so a cut can never leave part of the password behind.
            $message = str_replace([$database->password, addslashes($database->password)], '[REDACTED]', $e->getMessage());
            $database->forceFill(['last_error' => "{$step}: ".$e::class.': '.mb_substr($message, 0, 1000)])->save();
        }

        Log::critical('tenancy.provisioning_failed', ['tenant_key' => $tenant->key, 'step' => $step, 'error' => $e::class]);
        $this->audit->record('tenant.provisioning_failed', $tenant, after: ['step' => $step, 'error' => $e::class], domain: AuditDomain::Platform, tenant: $tenant->tenantKey());
    }

    /**
     * Locks the school's MySQL account after permanent deletion (Prompt 13, D13-4, §9.10.4): the database stays as the
     * restricted archive, and nothing can sign in to it with the school's credentials again. Queue/CLI only (D5-2).
     */
    public function lockAccount(TenantDatabase $database): void
    {
        if (! app()->runningInConsole()) {
            throw new LogicException('School database accounts are locked only on the queue worker or the CLI (decision D5-2).');
        }
        $this->provisioner()->statement("ALTER USER IF EXISTS {$this->account($database)} ACCOUNT LOCK");
    }

    private function provisioner(): Connection
    {
        return DB::connection('provisioner');
    }

    private function identifier(TenantDatabase $database): string
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,63}$/', $database->database) !== 1) {
            throw new LogicException('Unsafe school database name.');
        }

        return '`'.$database->database.'`';
    }

    private function account(TenantDatabase $database): string
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,31}$/', $database->username) !== 1) {
            throw new LogicException('Unsafe school database user name.');
        }

        $host = (string) config('alt.tenancy.user_host');

        if (preg_match('/^[A-Za-z0-9.%_-]{1,255}$/', $host) !== 1) {
            throw new LogicException('Unsafe school database user host.');
        }

        return "'{$database->username}'@'{$host}'";
    }
}
