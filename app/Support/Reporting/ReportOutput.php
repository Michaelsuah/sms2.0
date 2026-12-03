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
use App\Support\Reporting\Writers\CsvWriter;
use App\Support\Reporting\Writers\PdfWriter;
use App\Support\Reporting\Writers\ReportWriter;
use App\Support\Reporting\Writers\XlsxWriter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use LogicException;
use RuntimeException;
use ZipArchive;

/**
 * The single export service (ADR 0007, RPT-13, §17.4, §18.5). Every PDF and XLSX export goes through here:
 *
 *   filters (mandatory, config order) → writer → FileStore (private disk) → audit (sensitive read)
 *
 * Data exports of several tables (the school's structured export, §9.10.5) use archive(): the same filters, CSV files
 * in one ZIP with a manifest of row counts and SHA-256 checksums, stored and audited the same way.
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

    /**
     * Several tables as CSV files in one ZIP with manifest.json (the RPT-13 header, row counts and SHA-256 per file).
     * Every table passes every mandatory filter first. The caller names where the archive is stored and who owns it.
     *
     * @param  array<string, ReportTable>  $tables  file name (lower case, no extension) => table
     * @param  array<string, mixed>  $notes  extra manifest entries
     * @return array{file: FileObject|TenantFileObject, manifest: array<string, mixed>}
     */
    public function archive(array $tables, ReportContext $context, StoredFile $target, array $notes = [], ?Authenticatable $user = null): array
    {
        if ($target->extension !== 'zip') {
            throw new LogicException('An archive export is stored as a ZIP file.');
        }
        $filters = $this->filters();
        if ($context->level === ReportLevel::AboveSchool && ! $this->hasSuppression($filters)) {
            throw new ExportRefused('Exports above school level are not available until small-count suppression (D-59) is in place.');
        }

        $writer = new CsvWriter;
        $manifest = ['header' => $context->headerLines(), 'format' => 'CSV (UTF-8, comma separated, header row)', 'files' => [], ...$notes];
        $tmp = tempnam(sys_get_temp_dir(), 'alt-archive-');
        try {
            $zip = new ZipArchive;
            if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The export archive could not be created.');
            }
            foreach ($tables as $name => $table) {
                if (preg_match('/^[a-z0-9_]{1,64}$/', $name) !== 1) {
                    throw new LogicException('Archive file names are lower-case letters, digits and underscores.');
                }
                foreach ($filters as $filter) {
                    $table = $filter->apply($table, $context, ReportFormat::Csv);
                }
                $csv = $writer->write($table, $context);
                $zip->addFromString($name.'.csv', $csv);
                $manifest['files'][] = ['file' => $name.'.csv', 'title' => $table->title, 'rows' => count($table->rows), 'sha256' => hash('sha256', $csv)];
            }
            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $zip->close();
            $bytes = (string) file_get_contents($tmp);
        } finally {
            if (is_string($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
        }

        $file = $this->files->put($bytes, $target, $context->tenant, $user, platformFile: $context->tenant === null);
        $this->audit->recordRead(
            'export.generated',
            AuditSubject::fromModel($file),
            reason: 'Data archive — '.$context->scope.' — '.count($tables).' CSV files',
            domain: $context->tenant === null ? AuditDomain::Platform : AuditDomain::School,
        );

        return ['file' => $file, 'manifest' => $manifest];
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
            ReportFormat::Csv => throw new LogicException('CSV is written only inside an archive (archive()).'),
        };
    }
}
