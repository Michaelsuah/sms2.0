<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Livewire;

use App\Livewire\Ui\DataTable;
use App\Livewire\Ui\Table\Column;
use App\Livewire\Ui\Table\Filter;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\OnboardingStatus;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Onboarding records (Prompt 12 task 1; P09-F2: new platform lists use the DataTable, so they show as cards on
 * phones). No contact data is listed. Authorized on every request (onboarding.manage, onboarding.approve or
 * tenant.provision, platform domain, platform.tenancy released).
 */
final class OnboardingRecordsTable extends DataTable
{
    use FeatureGatedComponent;

    protected function featureKey(): string
    {
        return 'platform.tenancy';
    }

    protected function authorizeTable(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser && app(OnboardingAuthority::class)->allowsAny($user, OnboardingAuthority::MANAGE, OnboardingAuthority::APPROVE, OnboardingAuthority::PROVISION);
    }

    protected function recordName(): string
    {
        return 'onboarding record';
    }

    protected function columns(): array
    {
        return [
            Column::text('school_name', 'School', sortable: true, primary: true),
            Column::text('reference', 'Reference', sortable: true),
            Column::text('place', 'County and district'),
            Column::status('status', 'Status', sortable: true),
            Column::text('updated', 'Last change', sortable: true),
        ];
    }

    protected function filterDefinitions(): array
    {
        $statuses = [];
        foreach (OnboardingStatus::cases() as $case) {
            $statuses[$case->value] = $case->label();
        }

        return [new Filter('status', 'Status', $statuses, 'Any status'), new Filter('source', 'Came from', ['platform' => 'AfroLandTech staff', 'application' => 'Public application'], 'Anywhere')];
    }

    protected function emptyState(): array
    {
        return ['title' => 'No onboarding records yet', 'description' => 'Start a record for the next school that joins AfroLandTech.',
            'action' => app(OnboardingAuthority::class)->allows(auth('platform')->user() instanceof CentralUser ? auth('platform')->user() : null, OnboardingAuthority::MANAGE)
                ? ['New onboarding record', route('platform.onboarding.create')] : null];
    }

    protected function rows(): LengthAwarePaginator
    {
        $sort = match ($this->sortColumn()) {
            'school_name' => 'school_name', 'reference' => 'reference', 'status' => 'status', default => 'updated_at',
        };
        $direction = $this->sortColumn() === null ? 'desc' : ($this->sortDescending() ? 'desc' : 'asc');
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search));

        $page = OnboardingRecord::query()->with(['county', 'district'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('school_name', 'like', '%'.$search.'%')->orWhere('reference', 'like', $search.'%')))
            ->when(($f = $this->activeFilters()['status'] ?? null) !== null, fn ($q) => $q->where('status', $f))
            ->when(($s = $this->activeFilters()['source'] ?? null) !== null, fn ($q) => $q->where('source', $s))
            ->orderBy($sort, $direction)->paginate($this->perPage());

        $page->setCollection($page->getCollection()->map(fn (OnboardingRecord $r) => [
            'id' => $r->id,
            'url' => route('platform.onboarding.show', ['reference' => $r->reference]),
            'school_name' => $r->school_name,
            'reference' => $r->reference,
            'place' => trim(($r->county?->label() ?? '—').' · '.($r->district?->label() ?? '—')),
            'status' => ['status' => $r->status->tone(), 'text' => $r->status->label()],
            'updated' => $r->updated_at->format('j M Y H:i'),
        ]));

        /** @var LengthAwarePaginator<int, array<string, mixed>> $page */
        return $page;
    }
}
