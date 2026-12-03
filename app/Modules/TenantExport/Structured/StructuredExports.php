<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Structured;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileLifecycle;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use App\Support\Files\TenantFileObject;
use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportLevel;
use App\Support\Reporting\ReportOutput;
use App\Support\Reporting\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The school's structured self-service export (§9.10.5, OFF-05): a ZIP of CSV files (one per dataset) with a manifest
 * of row counts and SHA-256 checksums, generated on the queue inside the school, stored in the school's OWN storage,
 * downloaded by a school user holding export.data. Offered at Cancellation Requested, during grace and at the final
 * warning (the lifecycle notices say so), and available on request at any time. Offering or generating an export never
 * extends the timeline. Every request, generation and download is logged (structured_exports + the school audit log).
 */
final class StructuredExports
{
    public const PERMISSION = 'export.data';

    /** A queued or running export older than this is treated as lost (worker died) and marked failed (code review C13-5). */
    public const STALE_MINUTES = 60;

    public function __construct(
        private readonly TenantContext $context,
        private readonly Permissions $permissions,
        private readonly RuntimeFeatureGate $features,
        private readonly FileStore $files,
        private readonly ReportOutput $output,
        private readonly AuditLogger $audit,
    ) {}

    /** Inside the user's resolved school only. */
    public function request(SchoolUser $by): StructuredExport
    {
        $tenant = $this->currentTenant();
        $this->authorize($by, $tenant, FeatureAction::Export);

        return DB::connection('central')->transaction(function () use ($by, $tenant) {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            StructuredExport::query()->where('tenant_id', $tenant->id)->whereIn('status', ['queued', 'running'])
                ->where('requested_at', '<', CarbonImmutable::now('UTC')->subMinutes(self::STALE_MINUTES))
                ->update(['status' => 'failed', 'error' => 'The export did not finish in time. Request a new one.', 'updated_at' => CarbonImmutable::now('UTC')]);
            if (StructuredExport::query()->where('tenant_id', $tenant->id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new LifecycleRefused('An export of your school is already being prepared. It will appear below when ready.');
            }

            $export = new StructuredExport;
            $export->forceFill([
                'tenant_id' => $tenant->id, 'requested_by' => (string) $by->getAuthIdentifier(), 'offer_stage' => self::stageOf($tenant),
                'status' => 'queued', 'requested_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $this->audit->record('export.structured_requested', $export, after: ['offer_stage' => $export->offer_stage], domain: AuditDomain::School);
            dispatch((new StructuredExportJob($export->id))->forTenant($tenant))->afterCommit();

            return $export;
        });
    }

    /** The job body: inside the school (purpose Offboarding). */
    public function generate(string $exportId): StructuredExport
    {
        $tenant = $this->currentTenant();
        $export = StructuredExport::query()->whereKey($exportId)->where('tenant_id', $tenant->id)->firstOrFail();
        if ($export->status !== 'queued') {
            return $export;
        }
        $export->forceFill(['status' => 'running'])->save();

        try {
            $tables = [];
            $counts = [];
            foreach (StructuredDatasets::all() as $name => $dataset) {
                // Inactive modules are still exported (P08-F4: archive export stays available after deactivation).
                if (! $this->features->permits($dataset['feature'], FeatureAction::ArchiveExport)) {
                    continue;
                }
                $tables[$name] = $this->table($dataset['title'], $dataset['table'], $dataset['columns']);
                $counts[$name] = count($tables[$name]->rows);
            }

            $context = new ReportContext(
                generatedBy: 'School user '.$export->requested_by, scope: 'School '.$tenant->school_code.' — structured data export',
                completeness: 'Every row of the listed datasets at generation time', level: ReportLevel::School, tenant: $tenant->tenantKey(),
            );
            $result = $this->output->archive($tables, $context, new StoredFile('tenant-export', 'zip', self::PERMISSION, 'export', 'structured_export', $export->id), [
                'school_code' => $tenant->school_code,
                'documents' => 'Issued academic documents are added to this export when the documents module is in use (Prompt 27); none are stored yet.',
                'formula_protection' => 'A cell that begins with =, +, - or @ (also after spaces), a tab or a carriage return starts with an apostrophe so spreadsheet programs never run it as a formula. Negative numbers therefore appear as \'-5; remove the apostrophe to calculate with them.',
            ]);
            $file = $result['file'];

            $export->forceFill([
                'status' => 'ready', 'datasets' => $counts, 'file_id' => $file->id, 'checksum_sha256' => $file->checksum_sha256, 'size_bytes' => $file->size_bytes,
                'ready_at' => CarbonImmutable::now('UTC'), 'expires_at' => CarbonImmutable::now('UTC')->addDays((int) config('alt.tenant_export.structured_expiry_days')),
            ])->save();
            $this->audit->record('export.structured_generated', $export, after: ['datasets' => $counts, 'sha256' => $file->checksum_sha256], domain: AuditDomain::School);
        } catch (\Throwable $e) {
            $export->forceFill(['status' => 'failed', 'error' => 'The export could not be generated ('.class_basename($e).').'])->save();

            throw $e;
        }

        return $export;
    }

    /** @return array{0: string, 1: TenantFileObject} the ZIP contents and its file record */
    public function download(SchoolUser $by, string $exportId): array
    {
        $tenant = $this->currentTenant();
        $this->authorize($by, $tenant, FeatureAction::Export);
        $export = StructuredExport::query()->whereKey($exportId)->where('tenant_id', $tenant->id)->first();
        if ($export === null || $export->status !== 'ready' || $export->file_id === null || $export->expires_at?->isPast()) {
            throw new LifecycleRefused('This export is not available. Request a new one.');
        }
        $file = TenantFileObject::query()->find($export->file_id);
        if (! $file instanceof TenantFileObject || $file->lifecycle_state !== FileLifecycle::Active) {
            throw new LifecycleRefused('This export is not available. Request a new one.');
        }

        $contents = $this->files->contents($file);
        $export->forceFill(['downloads' => $export->downloads + 1, 'last_downloaded_at' => CarbonImmutable::now('UTC')])->save();
        $this->audit->recordRead('export.structured_downloaded', $export, domain: AuditDomain::School);

        return [$contents, $file];
    }

    /** Called when the job fails for good: the school can request a new export at once (code review C13-5). */
    public static function markFailed(string $exportId): void
    {
        StructuredExport::query()->whereKey($exportId)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => 'The export could not be generated. Request a new one.', 'updated_at' => CarbonImmutable::now('UTC')]);
    }

    /** Where in the lifecycle the export was taken (§9.10.5 offer points). */
    public static function stageOf(Tenant $tenant): string
    {
        return match (true) {
            $tenant->status === TenantStatus::CancellationRequested => 'cancellation_requested',
            $tenant->cancelled_at !== null && $tenant->finalWarningStarted() => 'final_warning',
            $tenant->status === TenantStatus::Suspended && $tenant->cancelled_at !== null => 'grace',
            $tenant->status === TenantStatus::Archived => 'retention',
            default => 'on_request',
        };
    }

    public function authorize(SchoolUser $by, Tenant $tenant, FeatureAction $action = FeatureAction::View): void
    {
        if ($by->tenantId() !== $tenant->id || ! $this->permissions->has($by, self::PERMISSION) || ! $this->features->permits('platform.tenant_export', $action)) {
            throw new AuthorizationException('You are not permitted to export your school\'s data.');
        }
    }

    private function currentTenant(): Tenant
    {
        return Tenant::query()->findOrFail($this->context->requireTenantId());
    }

    /** @param  list<string>  $columns */
    private function table(string $title, string $table, array $columns): ReportTable
    {
        $rows = [];
        DB::connection('tenant')->table($table)->select($columns)->orderBy($columns[0])->chunk(500, function ($chunk) use (&$rows, $columns) {
            foreach ($chunk as $row) {
                $rows[] = array_map(fn (string $c) => self::cell($row->{$c} ?? null), $columns);
            }
        });

        return new ReportTable($title, $columns, $rows);
    }

    private static function cell(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }
}
