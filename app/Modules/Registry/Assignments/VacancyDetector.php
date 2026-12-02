<?php

declare(strict_types=1);

namespace App\Modules\Registry\Assignments;

use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\GovernanceRole;
use App\Modules\Registry\Models\RegistryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Unfilled assignments (§8.6.4, GOV-01): an active district with no active District Education Officer, or an active
 * county with no active County Education Officer, on a date. Flagged to AfroLandTech on the governance assignment
 * screen and by registries:flag-vacancies (scheduled daily). An acting officer covers the gap but the post is still
 * listed as vacant, with the acting cover shown.
 */
final class VacancyDetector
{
    /** @return list<array{level: string, code: string, name: string, acting_until: ?string}> */
    public function vacancies(?CarbonImmutable $on = null): array
    {
        $day = ($on ?? CarbonImmutable::now('UTC'))->toDateString();
        $vacant = [];

        foreach ([[District::class, 'district_id', GovernanceRole::Deo, 'district'], [County::class, 'county_id', GovernanceRole::CountyOfficer, 'county']] as [$model, $column, $role, $level]) {
            // A post held only by a suspended account is vacant (code review C10-8).
            $active = fn (bool $acting) => DB::connection('central')->table('governance_assignments')
                ->join('central_users as u', 'u.id', '=', 'governance_assignments.central_user_id')->where('u.status', 'active')
                ->where('role', $role->value)->where('is_acting', $acting)
                ->where('governance_assignments.effective_from', '<=', $day)
                ->where(fn ($q) => $q->whereNull('governance_assignments.effective_to')->orWhere('governance_assignments.effective_to', '>=', $day));

            $filled = $active(false)->pluck('governance_assignments.'.$column)->filter()->all();
            $actingUntil = $active(true)->get(['governance_assignments.'.$column.' as target', 'governance_assignments.effective_to'])->groupBy('target')
                ->map(fn ($rows) => (string) $rows->max('effective_to'))->all();

            $records = $model::query()->where('status', RegistryStatus::Active->value)->whereNotIn('id', $filled)->orderBy('code')->get(['id', 'code', 'name']);
            foreach ($records as $record) {
                $vacant[] = ['level' => $level, 'code' => (string) $record->code, 'name' => (string) $record->name, 'acting_until' => $actingUntil[$record->id] ?? null];
            }
        }

        return $vacant;
    }
}
