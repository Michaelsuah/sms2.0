<?php

declare(strict_types=1);

namespace App\Livewire\Ui;

use App\Livewire\Ui\Table\BulkAction;
use App\Livewire\Ui\Table\Column;
use App\Livewire\Ui\Table\EnforcesTableAuthorization;
use App\Livewire\Ui\Table\Filter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Base of every list screen (Prompt 09, §30.1 "Livewire-powered tables are the default"): debounced search, sort,
 * filters, pagination, row selection, bulk actions, a card view on phones and a helpful empty state.
 *
 * Rules for subclasses:
 * - rows() returns display-ready rows (each an array with 'id' and one value per column key) from a TENANT-SCOPED
 *   service, never a query written in the view (tests/Arch/ViewsAndComponentsTest.php). Apply $this->search, the
 *   validated sort ($this->sortColumn(), $this->sortDirection) and $this->activeFilters() there.
 * - authorizeTable() (abstract) runs on mount AND every later request (EnforcesTableAuthorization, SEC9-02): check the
 *   permission, domain and scope there. A feature-gated table also uses FeatureGatedComponent.
 * - Bulk actions fail closed: authorizeBulk() refuses unless the subclass overrides it, and handleBulk() must re-scope
 *   the selected ids through its own scoped query, because $selected comes from the browser. A bulk action is a write:
 *   it needs the feature to be writable (requireWritable() of FeatureGatedComponent, SEC9-03); a table without a
 *   feature refuses bulk actions unless bulkWithoutFeature() says otherwise.
 * - The search text is never written to the URL (§24 "never place personal data in URLs": it may be a learner's name).
 *
 * @phpstan-type Row array<string, mixed>
 */
abstract class DataTable extends Component
{
    use EnforcesTableAuthorization;
    use Toasts;
    use WithPagination;

    public const PER_PAGE_OPTIONS = [10, 15, 25, 50];

    public string $search = '';

    public ?string $sortBy = null;

    public string $sortDirection = 'asc';

    /** Phone sort control ("key:asc" / "key:desc"); validated against the sortable columns like the headers. */
    public string $sortChoice = '';

    /** @var array<string, mixed> browser input: only declared filters and options are ever used (activeFilters) */
    public array $filters = [];

    /** @var array<int, mixed> browser input: ids are re-scoped by the subclass before any action (handleBulk) */
    public array $selected = [];

    public int $perPage = 15;

    /** True when the current user may use this table at all (permission, domain, scope). Runs on every request. */
    abstract protected function authorizeTable(): bool;

    /** @return list<Column> */
    abstract protected function columns(): array;

    /** @return LengthAwarePaginator<int, Row> */
    abstract protected function rows(): LengthAwarePaginator;

    /** Plain-language label of one record, e.g. "school" (used in "3 schools selected"). */
    protected function recordName(): string
    {
        return 'record';
    }

    /** @return list<Filter> */
    protected function filterDefinitions(): array
    {
        return [];
    }

    /** @return list<BulkAction> */
    protected function bulkActions(): array
    {
        return [];
    }

    /** What the empty state says, and the next action as [label, url] (§30.3 helpful empty states). */
    protected function emptyState(): array
    {
        return ['title' => 'Nothing here yet', 'description' => null, 'action' => null];
    }

    /**
     * Only for tables that belong to no feature (the developer gallery). Every module table is feature-gated, and its
     * bulk actions then require the feature to be writable (Active, §8.7.4).
     */
    protected function bulkWithoutFeature(): bool
    {
        return false;
    }

    /** Refuses every bulk action unless the subclass authorizes it on the server (fail closed). */
    protected function authorizeBulk(string $action): void
    {
        throw new AuthorizationException('This action is not available.');
    }

    /**
     * Runs an authorized bulk action on ids the subclass has re-scoped; returns the message for the success toast.
     *
     * @param  list<string>  $ids
     */
    protected function handleBulk(string $action, array $ids): string
    {
        throw new AuthorizationException('This action is not available.');
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr(trim($this->search), 0, 100);
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, self::PER_PAGE_OPTIONS, true)) {
            $this->perPage = 15;
        }
        $this->resetPage();
    }

    public function sort(string $key): void
    {
        if (! in_array($key, $this->sortableKeys(), true)) {
            return;
        }

        $this->sortDirection = $this->sortBy === $key && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $key;
        $this->sortChoice = $key.':'.$this->sortDirection;
        $this->resetPage();
    }

    public function updatedSortChoice(): void
    {
        [$key, $direction] = array_pad(explode(':', $this->sortChoice, 2), 2, 'asc');
        if (! in_array($key, $this->sortableKeys(), true)) {
            $this->sortBy = null;
            $this->sortChoice = '';

            return;
        }

        $this->sortBy = $key;
        $this->sortDirection = $direction === 'desc' ? 'desc' : 'asc';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->filters = [];
        $this->search = '';
        $this->selected = [];
        $this->resetPage();
    }

    /** Selects every row on the current page (ids re-read from rows(), never taken from the browser), or clears them. */
    public function togglePage(): void
    {
        $ids = array_map(fn (array $row) => (string) $row['id'], $this->rows()->items());
        $this->selected = $ids !== [] && array_diff($ids, $this->selected) === [] ? [] : $ids;
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function runBulk(string $action): void
    {
        $definition = collect($this->bulkActions())->firstWhere('key', $action);
        if (! $definition instanceof BulkAction) {
            return;
        }

        $ids = array_values(array_unique(array_filter($this->selected, fn ($id) => is_string($id) && $id !== '' && strlen($id) <= 64)));
        if ($ids === []) {
            $this->toast('warning', 'Select at least one '.$this->recordName().' first.');

            return;
        }

        // A bulk action changes data: the feature must permit writing (Read-only refuses), SEC9-03.
        if (method_exists($this, 'requireWritable')) {
            $this->requireWritable();
        } elseif (! $this->bulkWithoutFeature()) {
            throw new AuthorizationException('This action is not available.');
        }

        $this->authorizeBulk($action);
        $message = $this->handleBulk($action, $ids);
        $this->selected = [];
        $this->toast('success', $message);
    }

    /** The sort column, only when it is a declared sortable column (never raw input). */
    protected function sortColumn(): ?string
    {
        return in_array($this->sortBy, $this->sortableKeys(), true) ? $this->sortBy : null;
    }

    protected function sortDescending(): bool
    {
        return $this->sortDirection === 'desc';
    }

    /** @return array<string, string> filter key => value, only for declared filters and declared option values */
    protected function activeFilters(): array
    {
        $active = [];
        foreach ($this->filterDefinitions() as $filter) {
            $value = $this->filters[$filter->key] ?? '';
            if (is_string($value) && $value !== '' && array_key_exists($value, $filter->options)) {
                $active[$filter->key] = $value;
            }
        }

        return $active;
    }

    /** @return list<string> */
    private function sortableKeys(): array
    {
        return array_values(array_map(fn (Column $c) => $c->key, array_filter($this->columns(), fn (Column $c) => $c->sortable)));
    }

    protected function perPage(): int
    {
        return in_array($this->perPage, self::PER_PAGE_OPTIONS, true) ? $this->perPage : 15;
    }

    public function render(): View
    {
        $columns = $this->columns();

        return view('livewire.ui.data-table', [
            'columns' => $columns,
            'primary' => collect($columns)->firstWhere('primary', true) ?? $columns[0],
            'rows' => $this->rows(),
            'filterDefinitions' => $this->filterDefinitions(),
            'bulkActions' => $this->bulkActions(),
            'recordName' => $this->recordName(),
            'empty' => $this->emptyState(),
            'filtering' => $this->search !== '' || $this->activeFilters() !== [],
            'tableLabel' => $this->tableLabel(),
            'sortColumn' => $this->sortColumn(),
            'sortDesc' => $this->sortDescending(),
        ]);
    }

    protected function tableLabel(): string
    {
        return ucfirst($this->recordName()).' list';
    }
}
