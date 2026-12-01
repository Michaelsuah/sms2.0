<?php

declare(strict_types=1);

namespace Tests\Fixtures\Ui;

use App\Livewire\Ui\DataTable;
use App\Livewire\Ui\Table\BulkAction;
use App\Livewire\Ui\Table\Column;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

/** A table that declares a bulk action but does not authorize it, and has no feature: the base class must refuse. */
final class PlainTable extends DataTable
{
    /** Toggled by tests to show the check runs on every request. */
    public static bool $allowed = true;

    protected function authorizeTable(): bool
    {
        return self::$allowed;
    }

    protected function columns(): array
    {
        return [Column::text('name', 'Name', primary: true)];
    }

    protected function bulkActions(): array
    {
        return [new BulkAction('delete', 'Delete', 'Delete them.', true)];
    }

    protected function rows(): LengthAwarePaginator
    {
        return new Paginator([['id' => 'r1', 'name' => 'Row 1']], 1, 15, 1);
    }
}
