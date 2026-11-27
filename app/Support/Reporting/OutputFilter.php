<?php

declare(strict_types=1);

namespace App\Support\Reporting;

/**
 * A mandatory step in the export pipeline (ADR 0007). Every export passes through every filter listed in
 * config('alt.reporting.filters'), in order, before any writer sees it. The D-59 small-count suppression filter
 * (Prompt 34) is one of these and answers true from suppressesSmallCounts().
 */
interface OutputFilter
{
    public function apply(ReportTable $table, ReportContext $context, ReportFormat $format): ReportTable;

    /** True only for the shared D-59 suppression filter. */
    public function suppressesSmallCounts(): bool;
}
