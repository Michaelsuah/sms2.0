<?php

declare(strict_types=1);

namespace App\Modules\Registry\Actions;

use App\Modules\Registry\Assignments\GovernanceAssignments;
use App\Modules\Registry\Codes\CodeAllocator;
use App\Modules\Registry\Codes\CodeLimits;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Models\CodeCounter;
use App\Modules\Registry\Models\Country;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\RegistryStatus;
use App\Modules\Registry\Models\School;
use App\Modules\Registry\Models\SchoolDistrictAssignment;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The only writer of the geographic registries (Prompt 10, GEO-01, GEO-02, GEO-03, §8.5, D-39, D-52).
 *
 *  - Codes are generated here, never typed: county = platform sequence (2 digits); district = county code + county
 *    sequence (3 digits, at most 99, D-52); school = district code + district sequence (3 digits, at most 999).
 *  - Each sequence comes from CodeAllocator (locked counter row) inside the same transaction as the insert.
 *  - A missing or inactive parent, or a code that does not start with its parent's code, is refused.
 *  - Names and statuses change only through rename()/setStatus(), audited with a reason; codes never change.
 *  - A school's current administrative district is a dated assignment (reassign()); its code never changes.
 * Every call is authorised by RegistryAuthority (platform, registry.manage, feature write) and audited.
 */
final class RegistryService
{
    public function __construct(
        private readonly RegistryAuthority $authority,
        private readonly CodeAllocator $codes,
        private readonly AuditLogger $audit,
        private readonly GovernanceAssignments $assignments,
    ) {}

    public function registerCounty(RegistryActor $actor, string $name, string $countryCode = Country::LIBERIA): Registered
    {
        $this->authority->require($actor, RegistryAuthority::REGISTRY);
        $name = $this->cleanName($name, 120);

        return $this->transaction(function () use ($actor, $name, $countryCode) {
            $country = Country::query()->where('code', $countryCode)->first() ?? throw new RegistryRefused('That country is not in the registry.');
            $sequence = $this->codes->next('platform', 'counties', 'The registry already has 99 counties, the most the 2-digit county code allows (§8.5). No county was created.');
            $code = str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);

            $county = new County;
            $county->forceFill(['country_id' => $country->id, 'code' => $code, 'sequence' => $sequence, 'name' => $name,
                'status' => RegistryStatus::Active, 'created_by' => $actor->id()]);
            $this->saveUnique($county, 'A county with this name already exists.');
            $this->createCounter('county', $county->id);

            $this->audit->record('registry.county_registered', $county, after: ['code' => $code, 'name' => $name], domain: AuditDomain::Platform, actor: $actor->audit());

            return new Registered($county, $this->limitWarnings($actor, 'platform', $sequence, 'The registry now has '.$sequence.' of 99 counties'));
        });
    }

    public function registerDistrict(RegistryActor $actor, string $countyId, string $name): Registered
    {
        $this->authority->require($actor, RegistryAuthority::REGISTRY);
        $name = $this->cleanName($name, 120);

        return $this->transaction(function () use ($actor, $countyId, $name) {
            $county = County::query()->whereKey($countyId)->lockForUpdate()->first() ?? throw new RegistryRefused('Choose a county from the registry.');
            if (! $county->isActive()) {
                throw new RegistryRefused("County {$county->label()} is inactive for new registrations, so no district can be added to it (§8.5).");
            }

            $sequence = $this->codes->next('county', $county->id, "County {$county->label()} already has 99 districts. A county can never have more than 99 districts (D-52 hard limit). No district was created.");
            $code = $county->code.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $this->assertPrefix($code, $county->code);

            $district = new District;
            $district->forceFill(['county_id' => $county->id, 'code' => $code, 'sequence' => $sequence, 'name' => $name,
                'status' => RegistryStatus::Active, 'created_by' => $actor->id()]);
            $this->saveUnique($district, "County {$county->label()} already has a district with this name.");
            $this->createCounter('district', $district->id);

            $this->audit->record('registry.district_registered', $district, after: ['code' => $code, 'name' => $name, 'county' => $county->code], domain: AuditDomain::Platform, actor: $actor->audit());

            return new Registered($district, $this->limitWarnings($actor, 'county', $sequence, "County {$county->label()} now has {$sequence} of 99 districts (D-52 hard limit)"));
        });
    }

    public function registerSchool(RegistryActor $actor, string $districtId, string $name, ?CarbonImmutable $registeredOn = null): Registered
    {
        $this->authority->require($actor, RegistryAuthority::REGISTRY, RegistryAuthority::SCHOOL_REGISTRATION);
        $name = $this->cleanName($name, 160);
        $registeredOn = ($registeredOn ?? CarbonImmutable::now('UTC'))->startOfDay();

        return $this->transaction(function () use ($actor, $districtId, $name, $registeredOn) {
            // A shared lock is enough to keep the parent active while the school is created; the counter row
            // serialises the sequence itself.
            $district = District::query()->whereKey($districtId)->sharedLock()->first() ?? throw new RegistryRefused('Choose a district from the registry.');
            $county = County::query()->whereKey($district->county_id)->sharedLock()->firstOrFail();
            if (! $district->isActive() || ! $county->isActive()) {
                throw new RegistryRefused("District {$district->label()} is inactive for new registrations (or its county is), so no school can be registered in it (§8.5).");
            }

            $sequence = $this->codes->next('district', $district->id, "District {$district->label()} already has 999 schools, the most the school code allows (§8.5). No school was registered.");
            $code = $district->code.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $this->assertPrefix($code, $district->code);

            $school = new School;
            $school->forceFill(['registration_district_id' => $district->id, 'code' => $code, 'sequence' => $sequence, 'name' => $name,
                'status' => RegistryStatus::Active, 'created_by' => $actor->id()]);
            $school->save();

            (new SchoolDistrictAssignment)->forceFill(['school_id' => $school->id, 'district_id' => $district->id, 'effective_from' => $registeredOn,
                'changed_by' => $actor->id(), 'reason' => 'Registered in this district'])->save();

            $this->audit->record('registry.school_registered', $school, after: ['code' => $code, 'name' => $name, 'district' => $district->code], domain: AuditDomain::Platform, actor: $actor->audit());

            return new Registered($school, $this->limitWarnings($actor, 'district', $sequence, "District {$district->label()} now has {$sequence} of 999 schools"));
        });
    }

    /** Corrects a name (§8.5 "names may be corrected through audited platform actions; codes may not"). */
    public function rename(RegistryActor $actor, County|District|School $record, string $name, string $reason): void
    {
        $this->authority->require($actor, RegistryAuthority::REGISTRY);
        $name = $this->cleanName($name, $record instanceof School ? 160 : 120);
        $reason = $this->cleanReason($reason);

        $this->transaction(function () use ($actor, $record, $name, $reason) {
            $fresh = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $before = $fresh->name;
            if ($before === $name) {
                throw new RegistryRefused('The new name is the same as the current one.');
            }
            $fresh->forceFill(['name' => $name]);
            $this->saveUnique($fresh, 'Another record under the same parent already has this name.');
            $record->setRawAttributes($fresh->getAttributes(), true);

            $this->audit->record('registry.'.$this->kind($record).'_renamed', $fresh, before: ['name' => $before], after: ['name' => $name, 'code' => $fresh->code], reason: $reason, domain: AuditDomain::Platform, actor: $actor->audit());
        });
    }

    /** Deactivates (closed to new registrations; the code is kept) or reactivates a record (§8.5). */
    /** @return list<string> warnings for the administrator (code review C10-9) */
    public function setStatus(RegistryActor $actor, County|District|School $record, RegistryStatus $status, string $reason): array
    {
        $this->authority->require($actor, RegistryAuthority::REGISTRY);
        $reason = $this->cleanReason($reason);

        return $this->transaction(function () use ($actor, $record, $status, $reason) {
            $fresh = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $before = $fresh->status;
            if ($before === $status) {
                throw new RegistryRefused('The record already has this status.');
            }
            $fresh->forceFill(['status' => $status])->save();
            $record->setRawAttributes($fresh->getAttributes(), true);

            $action = $status === RegistryStatus::Active ? 'reactivated' : 'deactivated';
            $this->audit->record('registry.'.$this->kind($record).'_'.$action, $fresh, before: ['status' => $before->value], after: ['status' => $status->value, 'code' => $fresh->code], reason: $reason, domain: AuditDomain::Platform, actor: $actor->audit());

            return $status === RegistryStatus::Inactive && $fresh instanceof District ? $this->stillAssignedWarnings($fresh) : [];
        });
    }

    /**
     * After a merge or split the old district should have no schools and no officer left (D-39). Deactivation is not
     * refused (the order of steps is the administrator's), but what is still attached is listed.
     *
     * @return list<string>
     */
    private function stillAssignedWarnings(District $district): array
    {
        $today = CarbonImmutable::now('UTC');
        $schools = CurrentDistrict::asOf($today)->where('sda.district_id', $district->id)->count();
        $officers = DB::connection('central')->table('governance_assignments')->where('district_id', $district->id)
            ->where('effective_from', '<=', $today->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today->toDateString()))->count();

        $warnings = [];
        if ($schools > 0) {
            $warnings[] = "{$schools} school(s) are still assigned to {$district->label()}. Move them to their new district from each school's page.";
        }
        if ($officers > 0) {
            $warnings[] = "{$officers} governance assignment(s) to {$district->label()} are still in effect. End them on the governance assignment screen.";
        }

        return $warnings;
    }

    /**
     * Redistricting (D-39, GEO-03): the school's open assignment ends the day before $from and a new one starts on $from.
     * The school code, its registration district and every issued Student ID stay as they are. History is append-only:
     * only the latest (open) assignment can be split, so $from must be after its start.
     */
    public function reassign(RegistryActor $actor, School $school, string $districtId, CarbonImmutable $from, string $reason, ?string $supportingReference): SchoolDistrictAssignment
    {
        $this->authority->require($actor, RegistryAuthority::REGISTRY);
        $reason = $this->cleanReason($reason);
        $supportingReference = $supportingReference === null || trim($supportingReference) === '' ? null : mb_substr(trim($supportingReference), 0, 255);
        $from = $from->startOfDay();

        return $this->transaction(function () use ($actor, $school, $districtId, $from, $reason, $supportingReference) {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $district = District::query()->whereKey($districtId)->sharedLock()->first() ?? throw new RegistryRefused('Choose a district from the registry.');
            if (! $district->isActive()) {
                throw new RegistryRefused("District {$district->label()} is inactive, so no school can be assigned to it.");
            }

            /** @var SchoolDistrictAssignment|null $open */
            $open = SchoolDistrictAssignment::query()->where('school_id', $school->id)->whereNull('effective_to')->lockForUpdate()->first();
            if ($open === null) {
                throw new RegistryRefused('This school has no open district assignment.');
            }
            if ($open->district_id === $district->id) {
                throw new RegistryRefused('The school is already assigned to this district.');
            }
            if ($from->lte($open->effective_from)) {
                throw new RegistryRefused('The new assignment must start after the current one started ('.$open->effective_from->toDateString().'). Earlier history is never rewritten.');
            }

            $open->forceFill(['effective_to' => $from->subDay()])->save();
            // The DEO of the old district is no longer the next-level officer of this school (code review C10-1).
            $this->assignments->endActingForRedistrictedSchool($actor, $school, $from, $reason);
            $new = new SchoolDistrictAssignment;
            $new->forceFill(['school_id' => $school->id, 'district_id' => $district->id, 'effective_from' => $from,
                'changed_by' => $actor->id(), 'reason' => $reason, 'supporting_reference' => $supportingReference])->save();

            $this->audit->record('registry.school_reassigned', $school,
                before: ['district' => District::query()->whereKey($open->district_id)->value('code')],
                after: ['district' => $district->code, 'effective_from' => $from->toDateString(), 'supporting_reference' => $supportingReference, 'code' => $school->code],
                reason: $reason, domain: AuditDomain::Platform, actor: $actor->audit());

            return $new;
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function transaction(\Closure $work): mixed
    {
        return DB::connection('central')->transaction($work, 3);
    }

    private function createCounter(string $scopeType, string $scopeId): void
    {
        (new CodeCounter)->forceFill(['scope_type' => $scopeType, 'scope_id' => $scopeId, 'next_value' => 1])->save();
    }

    private function assertPrefix(string $code, string $parentCode): void
    {
        if (! str_starts_with($code, $parentCode)) {
            throw new RegistryRefused('The generated code does not start with its parent\'s code; nothing was created (§8.5).');
        }
    }

    private function saveUnique(County|District|School $record, string $duplicateMessage): void
    {
        try {
            $record->save();
        } catch (UniqueConstraintViolationException) {
            throw new RegistryRefused($duplicateMessage);
        }
    }

    /** @return list<string> */
    private function limitWarnings(RegistryActor $actor, string $scope, int $issued, string $message): array
    {
        if ($issued < CodeLimits::warnAt($scope)) {
            return [];
        }

        $left = CodeLimits::max($scope) - $issued;
        $warning = $message.($left === 0 ? '. The limit is reached: no more can be created.' : ". Only {$left} more can be created.");
        // Alert AfroLandTech as a parent approaches its limit (§8.5, §10.2.2 B "alerts AfroLandTech"): monitoring reads
        // this log line. Delivery to people through the Notification Engine is follow-up P18-F2.
        // After commit only: never logged for a rolled-back attempt, a deadlock retry or an import dry run (C10-5).
        DB::connection('central')->afterCommit(fn () => Log::warning('registry.limit_approaching', ['scope' => $scope, 'issued' => $issued, 'max' => CodeLimits::max($scope)]));
        $this->audit->record('registry.limit_approaching', null, after: ['scope' => $scope, 'issued' => $issued, 'max' => CodeLimits::max($scope)], domain: AuditDomain::Platform, actor: $actor->audit());

        return [$warning];
    }

    private function cleanName(string $name, int $max): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || mb_strlen($name) > $max) {
            throw new RegistryRefused("Enter a name of 1 to {$max} characters.");
        }

        return $name;
    }

    private function cleanReason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new RegistryRefused('Give a reason (3 to 500 characters); it is kept in the history.');
        }

        return $reason;
    }

    private function kind(County|District|School $record): string
    {
        return match (true) {
            $record instanceof County => 'county',
            $record instanceof District => 'district',
            default => 'school',
        };
    }
}
