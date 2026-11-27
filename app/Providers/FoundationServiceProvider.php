<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Audit\AuditLogger;
use App\Support\Encryption\FieldEncrypter;
use App\Support\Errors\ErrorReferences;
use App\Support\Http\RequestContext;
use App\Support\Logging\Redactor;
use App\Support\Modules\ModuleRegistry;
use App\Support\Money\MoneyColumns;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\NoResolvedTenant;
use Illuminate\Support\ServiceProvider;

/**
 * Cross-cutting foundations (Prompt 04, §29.A.6: never deactivatable). ADRs 0004–0007.
 */
final class FoundationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Fresh per request and per queued job (scoped), never shared between them.
        $this->app->scoped(RequestContext::class);
        $this->app->scoped(ErrorReferences::class);
        $this->app->scoped(AuditLogger::class);

        // Fallback only: the Tenancy module (Prompt 05, ADR 0008) binds the Tenant Database Resolver's context.
        $this->app->scopedIf(CurrentTenant::class, NoResolvedTenant::class);

        $this->app->singleton(Redactor::class, fn () => new Redactor(
            (array) config('alt.logging.redact_keys'),
            (array) config('alt.logging.redact_stems'),
            (array) config('alt.logging.redact_suffixes'),
        ));
        // Audit snapshots keep personal values for correction history (§18.5) and mask only secrets (ADR 0005 A7).
        $this->app->when(AuditLogger::class)->needs(Redactor::class)->give(fn () => new Redactor(
            (array) config('alt.audit.redact_keys'),
            (array) config('alt.audit.redact_stems'),
        ));
        $this->app->singleton(FieldEncrypter::class, fn () => new FieldEncrypter(
            config('alt.encryption.field_key'),
            (array) config('alt.encryption.previous_field_keys'),
            (string) config('alt.encryption.cipher'),
        ));

        ModuleRegistry::register($this->app, (array) config('alt.modules'));
    }

    public function boot(): void
    {
        MoneyColumns::register();
        $this->loadMigrationsFrom(database_path('migrations/central'));
    }
}
