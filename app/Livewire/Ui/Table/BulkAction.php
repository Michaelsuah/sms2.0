<?php

declare(strict_types=1);

namespace App\Livewire\Ui\Table;

/**
 * An action on the selected rows. $confirm is the exact sentence shown before it runs (§30.4); null only for routine,
 * reversible actions. The table's authorizeBulk() and handleBulk() decide on the server whether it may run.
 */
final readonly class BulkAction
{
    public function __construct(
        public string $key,
        public string $label,
        public ?string $confirm = null,
        public bool $danger = false,
    ) {}
}
