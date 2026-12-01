<?php

declare(strict_types=1);

namespace App\Livewire\Ui\Table;

/** A select filter. Only the listed option values are accepted (anything else is ignored), so a filter value never
 *  reaches a query unchecked. options: [value => label]. */
final readonly class Filter
{
    /** @param array<string, string> $options */
    public function __construct(
        public string $key,
        public string $label,
        public array $options,
        public string $allLabel = 'All',
    ) {}
}
