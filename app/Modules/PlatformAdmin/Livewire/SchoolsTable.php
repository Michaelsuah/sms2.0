<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Livewire\Ui\DataTable;
use App\Livewire\Ui\Table\Column;
use App\Livewire\Ui\Table\Filter;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Modules\PlatformAdmin\Support\PlatformSchools;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Tenancy\Models\TenantStatus;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Schools on the platform, with search and the §8.5 filters (GEO-05, PLT-01, AC3; P09-F2 DataTable, P10-F6). The
 * internal tenant id is never shown; each row opens the school's console page by its permanent code.
 */
final class SchoolsTable extends DataTable
{
    use FeatureGatedComponent;

    /** Who may see the platform school list. */
    public const PERMISSIONS = [OnboardingAuthority::MANAGE, OnboardingAuthority::APPROVE, OnboardingAuthority::PROVISION, OnboardingAuthority::SUPPORT, 'tenant.lifecycle'];

    protected function featureKey(): string
    {
        return 'platform.tenancy';
    }

    protected function authorizeTable(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser && app(OnboardingAuthority::class)->allowsAny($user, ...self::PERMISSIONS);
    }

    protected function recordName(): string
    {
        return 'school';
    }

    protected function columns(): array
    {
        return [
            Column::text('name', 'School', sortable: true, primary: true),
            Column::text('code', 'Code', sortable: true),
            Column::text('district', 'Current district'),
            Column::text('category', 'Category'),
            Column::status('tenant_status', 'Status'),
            Column::number('estimate', 'Estimated enrolment', sortable: true),
        ];
    }

    protected function filterDefinitions(): array
    {
        $statuses = [];
        foreach (TenantStatus::cases() as $case) {
            $statuses[$case->value] = ucfirst(str_replace('_', ' ', $case->value));
        }
        $county = $this->filters['county'] ?? '';

        return [
            new Filter('county', 'County', County::query()->orderBy('code')->get()->mapWithKeys(fn (County $c) => [$c->code => $c->label()])->all(), 'All counties'),
            new Filter('district', 'District', District::query()->when(is_string($county) && preg_match('/^\d{2}$/', $county) === 1, fn ($q) => $q->where('code', 'like', $county.'%'))
                ->orderBy('code')->get()->mapWithKeys(fn (District $d) => [$d->code => $d->label()])->all(), 'All districts'),
            new Filter('category', 'Category', SchoolCategory::query()->ordered()->pluck('name', 'key')->all(), 'All categories'),
            new Filter('level', 'Level', SchoolLevel::query()->ordered()->pluck('name', 'key')->all(), 'All levels'),
            new Filter('tenant_status', 'Status', $statuses, 'Any status'),
        ];
    }

    protected function emptyState(): array
    {
        return ['title' => 'No schools found', 'description' => 'Change the filters, or onboard a school.', 'action' => null];
    }

    protected function rows(): LengthAwarePaginator
    {
        $sort = match ($this->sortColumn()) {
            'code' => 's.code', 'estimate' => 'p.estimated_enrolment', default => 's.name',
        };
        /** @var array<string, string> $filters */
        $filters = array_map('strval', $this->activeFilters());

        $page = app(PlatformSchools::class)->query($filters, $this->search)
            ->orderBy($sort, $this->sortDescending() ? 'desc' : 'asc')
            ->select(['s.code', 's.name', 'd.code as district_code', 'd.name as district_name', 'cat.name as category', 't.status as tenant_status', 'p.estimated_enrolment'])
            ->paginate($this->perPage());

        $page->setCollection($page->getCollection()->map(fn ($r) => [
            'id' => $r->code,
            'url' => route('platform.console.school', ['code' => $r->code]),
            'name' => $r->name,
            'code' => $r->code,
            'district' => $r->district_code.' '.$r->district_name,
            'category' => $r->category ?? 'No profile yet',
            'tenant_status' => ['status' => $r->tenant_status === 'active' ? 'success' : 'warning', 'text' => ucfirst(str_replace('_', ' ', (string) $r->tenant_status))],
            'estimate' => $r->estimated_enrolment === null ? '—' : number_format((int) $r->estimated_enrolment),
        ]));

        /** @var LengthAwarePaginator<int, array<string, mixed>> $page */
        return $page;
    }
}
