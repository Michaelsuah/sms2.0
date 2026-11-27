<?php

declare(strict_types=1);

namespace App\Support\Reporting\Writers;

use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportTable;

/**
 * @internal Only ReportOutput uses writers (enforced by tests/Arch/ReportOutputOnlyTest.php).
 */
interface ReportWriter
{
    /** The file bytes. */
    public function write(ReportTable $table, ReportContext $context): string;

    public function extension(): string;
}
