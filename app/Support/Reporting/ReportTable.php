<?php

declare(strict_types=1);

namespace App\Support\Reporting;

use App\Support\Money\Money;
use InvalidArgumentException;

/**
 * A titled table of rows ready for output. Cells are strings, integers, Money or null — never floats.
 */
final readonly class ReportTable
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<mixed>>  $rows  validated: strings, integers, Money or null
     */
    public function __construct(
        public string $title,
        public array $columns,
        public array $rows,
    ) {
        if (trim($title) === '' || $columns === []) {
            throw new InvalidArgumentException('A report has a title and at least one column.');
        }

        foreach ($rows as $i => $row) {
            if (count($row) !== count($columns)) {
                throw new InvalidArgumentException("Row {$i} does not have one cell per column.");
            }
            foreach ($row as $cell) {
                if (! ($cell === null || is_string($cell) || is_int($cell) || $cell instanceof Money)) {
                    throw new InvalidArgumentException('Report cells are strings, integers, Money or empty.');
                }
            }
        }
    }

    /**
     * @param  callable(string|int|Money|null, int, int): (string|int|Money|null)  $map  cell, row index, column index
     */
    public function mapCells(callable $map): self
    {
        $rows = [];
        foreach ($this->rows as $r => $row) {
            $rows[] = array_map(fn ($cell, $c) => $map($cell, $r, $c), $row, array_keys($row));
        }

        return new self($this->title, $this->columns, $rows);
    }

    /** @return list<string> */
    public function displayRow(int $index): array
    {
        return array_map(fn ($cell) => match (true) {
            $cell === null => '',
            $cell instanceof Money => (string) $cell,
            default => (string) $cell,
        }, $this->rows[$index]);
    }
}
