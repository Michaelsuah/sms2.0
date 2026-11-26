<?php

declare(strict_types=1);

namespace App\Support\Reporting\Filters;

use App\Support\Reporting\OutputFilter;
use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportTable;

/**
 * Stops formula injection: a text cell starting with = + - @ tab or carriage return is prefixed with an apostrophe,
 * so a spreadsheet shows it as text instead of running it (OWASP CSV injection).
 */
final class SpreadsheetFormulaGuard implements OutputFilter
{
    public function apply(ReportTable $table, ReportContext $context): ReportTable
    {
        return $table->mapCells(fn ($cell) => is_string($cell) && $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$cell
            : $cell);
    }

    public function suppressesSmallCounts(): bool
    {
        return false;
    }
}
