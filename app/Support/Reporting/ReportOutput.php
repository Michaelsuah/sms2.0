<?php

declare(strict_types=1);

namespace App\Support\Reporting;

use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use App\Support\Files\FileObject;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use App\Support\Files\TenantFileObject;
use App\Support\Reporting\Writers\PdfWriter;
use App\Support\Reporting\Writers\ReportWriter;
use App\Support\Reporting\Writers\XlsxWriter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * The single export service (ADR 0007, RPT-13, §17.4, §18.5). Every PDF and XLSX export goes through here:
 *
 *   filters (mandatory, config order) → writer → FileStore (private disk) → audit (sensitive read)
 *
 * Exports above school level are refused until the D-59 suppression filter is registered (Prompt 34), so an
 * unsuppressed small count can never leave the platform in the meantime. Modules never call a writer or a PDF/XLSX
 * library directly (enforced by tests/Arch/ReportOutputOnlyTest.php).
 */
final class ReportOutput
{
    public function __construct(
        private readonly Container $container,
        private readonly FileStore $files,
        private readonly AuditLogger $audit,
    ) {}

    public function export(
        ReportTable $table,
        ReportContext $context,
        ReportFormat $format,
        Authenticatable $user,
        string $permissionsKey,
    ): FileObject|TenantFileObject {
        $filters = $this->filters();

        if ($context->level === ReportLevel::AboveSchool && ! $this->hasSuppression($filters)) {
            throw new ExportRefused('Exports above school level are not available until small-count suppression (D-59) is in place.');
        }

        foreach ($filters as $filter) {
            $table = $filter->apply($table, $context, $format);
        }

        $writer = $this->writer($format);
        $bytes = $writer->write($table, $context);

        $file = $this->files->put($bytes, new StoredFile(
            module: 'reports',
            extension: $writer->extension(),
            permissionsKey: $permissionsKey,
            retentionClass: 'export',
            ownerType: 'user',
            ownerId: (string) $user->getAuthIdentifier(),
        ), $context->tenant, $user, platformFile: $context->tenant === null);

        $this->audit->recordRead(
            'export.generated',
            AuditSubject::fromModel($file),
            reason: $table->title.' — '.$context->scope.' — '.$format->value,
            domain: $context->tenant === null ? AuditDomain::Platform : AuditDomain::School,
        );

        return $file;
    }

    /** @return list<OutputFilter> */
    private function filters(): array
    {
        $filters = [];
        foreach ((array) config('alt.reporting.filters') as $class) {
            $filter = $this->container->make($class);
            if (! $filter instanceof OutputFilter) {
                throw new LogicException("{$class} in config('alt.reporting.filters') is not an OutputFilter.");
            }
            $filters[] = $filter;
        }

        return $filters;
    }

    /** @param list<OutputFilter> $filters */
    private function hasSuppression(array $filters): bool
    {
        foreach ($filters as $filter) {
            if ($filter->suppressesSmallCounts()) {
                return true;
            }
        }

        return false;
    }

    private function writer(ReportFormat $format): ReportWriter
    {
        return match ($format) {
            ReportFormat::Pdf => new PdfWriter,
            ReportFormat::Xlsx => new XlsxWriter,
        };
    }
}
