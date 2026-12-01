<?php

declare(strict_types=1);

namespace App\Livewire\Ui\Gallery;

use App\Http\Controllers\Dev\ComponentGalleryController;
use App\Livewire\Ui\DataTable;
use App\Livewire\Ui\Table\BulkAction;
use App\Livewire\Ui\Table\Column;
use App\Livewire\Ui\Table\Filter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

/**
 * Data table on the component gallery (Prompt 09 task 9). Fictional, in-memory rows only (no database, no personal
 * data). Refuses to run outside the gallery environments, on mount and on every later request (authorizeTable).
 */
final class DemoTable extends DataTable
{
    protected function authorizeTable(): bool
    {
        return ComponentGalleryController::enabled();
    }

    protected function bulkWithoutFeature(): bool
    {
        return true; // gallery demonstration: no module, nothing is stored
    }

    protected function recordName(): string
    {
        return 'school';
    }

    protected function columns(): array
    {
        return [
            Column::text('name', 'School', sortable: true, primary: true),
            Column::text('county', 'County', sortable: true),
            Column::number('students', 'Students', sortable: true),
            Column::status('status', 'Status'),
        ];
    }

    protected function filterDefinitions(): array
    {
        $counties = array_unique(array_column(self::schools(), 'county'));
        sort($counties);

        return [new Filter('county', 'County', array_combine($counties, $counties), 'All counties')];
    }

    protected function bulkActions(): array
    {
        return [
            new BulkAction('review', 'Mark as reviewed'),
            new BulkAction('archive', 'Archive', 'The selected demo schools will be archived. This is a demonstration: nothing is stored.', danger: true),
        ];
    }

    protected function emptyState(): array
    {
        return ['title' => 'No schools yet', 'description' => 'Add your first school to see it here.', 'action' => null];
    }

    protected function authorizeBulk(string $action): void
    {
        if (! ComponentGalleryController::enabled()) {
            throw new AuthorizationException('The component gallery is not available here.');
        }
    }

    protected function handleBulk(string $action, array $ids): string
    {
        $known = array_intersect($ids, array_column(self::schools(), 'id'));

        return count($known).' demo '.(count($known) === 1 ? 'school' : 'schools').($action === 'archive' ? ' archived (demonstration only).' : ' marked as reviewed (demonstration only).');
    }

    protected function rows(): LengthAwarePaginator
    {
        $rows = collect(self::schools());
        $search = mb_strtolower(trim($this->search));
        if ($search !== '') {
            $rows = $rows->filter(fn (array $r) => str_contains(mb_strtolower($r['name']), $search));
        }
        foreach ($this->activeFilters() as $key => $value) {
            $rows = $rows->where($key, $value);
        }
        if (($sort = $this->sortColumn()) !== null) {
            $rows = $rows->sortBy($sort, SORT_NATURAL | SORT_FLAG_CASE, $this->sortDescending());
        }

        $page = $this->getPage();
        $perPage = $this->perPage();
        $items = $rows->values()->slice(($page - 1) * $perPage, $perPage)->map(fn (array $r) => [
            ...$r,
            'students' => number_format($r['students']),
            'status' => ['status' => $r['active'] ? 'success' : 'warning', 'text' => $r['active'] ? 'Active' : 'Read-only'],
        ])->values()->all();

        /** @var list<array<string, mixed>> $items */
        return new Paginator($items, $rows->count(), $perPage, $page);
    }

    /** @return list<array{id: string, name: string, county: string, students: int, active: bool}> */
    public static function schools(): array
    {
        $names = ['Paynesville Community', 'St. Teresa\'s Catholic', 'Gbarnga Central', 'Ganta United Methodist', 'Buchanan Bassa',
            'Kakata Rural', 'Harbel Firestone', 'Zwedru Public', 'Voinjama Multilateral', 'Sanniquellie Central', 'Tubmanburg Public',
            'Robertsport Lakeside', 'Greenville Sinoe', 'Harper Cape Palmas', 'Fish Town Central', 'Cestos City', 'Barclayville Public',
            'Bopolu Gbarpolu', 'Careysburg Community', 'Bensonville Academy', 'Clay-Ashland Mission'];
        $counties = ['Montserrado', 'Margibi', 'Bong', 'Nimba', 'Grand Bassa'];
        $rows = [];
        foreach (range(1, 42) as $i) {
            $rows[] = [
                'id' => sprintf('demo-%02d', $i),
                'name' => $names[($i - 1) % count($names)].' '.($i > count($names) ? 'Junior High' : 'High School'),
                'county' => $counties[$i % count($counties)],
                'students' => 120 + (($i * 37) % 900),
                'active' => $i % 6 !== 0,
            ];
        }

        return $rows;
    }
}
