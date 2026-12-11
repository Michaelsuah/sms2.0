<?php

declare(strict_types=1);

use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\FeatureCatalog;
use App\Modules\FeatureManagement\Catalog\FeatureLevel;
use App\Modules\FeatureManagement\Catalog\Foundations;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\Feature;
use App\Modules\FeatureManagement\Models\FeatureDependency;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

// AC1 (FEA-01, FEA-05, FEA-06, §8.7.1, §29.A, §29.B, §21, §21.1, D-49): the complete catalog is seeded from §29 with
// dependencies, release status and the base set.

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(DatabaseSeeder::class));

test('AC1: the seeder writes every catalog entry with level, parent, class, release status, jobs and permissions', function () {
    $definitions = FeatureCatalog::all();

    expect(Feature::query()->count())->toBe(count($definitions))->and(count($definitions))->toBeGreaterThanOrEqual(80);

    foreach ($definitions as $key => $d) {
        $row = Feature::query()->where('key', $key)->sole();
        expect($row->level)->toBe($d->level)
            ->and($row->parent_key)->toBe($d->parent)
            ->and($row->activation_class)->toBe($d->class)
            ->and($row->release_status)->toBe($d->initialRelease)
            ->and($row->deactivatable)->toBe($d->deactivatable)
            ->and($row->background_jobs)->toBe($d->jobs);
    }

    // §8.7.1 "default role permissions it introduces": e.g. payroll's segregated permissions.
    expect(Feature::query()->where('key', 'payroll')->sole()->default_permissions)->toContain('school.payroll.process', 'school.payroll.approve');
});

test('AC1: every §29.A module row has an entry (A.1 platform, A.2 governance, A.3 school, A.4 public)', function () {
    $expected = [
        // A.1 (F rows excluded: Multi-Tenant Database & Resolver; Platform Monitoring, Backup & Recovery)
        'platform.tenancy', 'platform.geography', 'platform.features', 'platform.billing', 'platform.sms', 'platform.mapping',
        'platform.learner_identity', 'platform.transfer_verification', 'platform.tenant_export', 'platform.devices', 'platform.learning_services',
        // A.2
        'governance.assignments', 'governance.school_reporting', 'governance.district_reporting', 'governance.county_reporting',
        'governance.national_reporting', 'governance.analytics', 'governance.inspection',
        // A.3
        'dashboard', 'school_configuration', 'users_roles', 'students', 'guardians', 'academic_year', 'classes', 'subjects', 'class_subjects',
        'timetable', 'class_sponsors', 'admissions', 'attendance', 'grades', 'results', 'promotion', 'documents', 'transfers', 'finance',
        'finance.funds', 'finance.holds', 'hr', 'payroll', 'communication', 'sms', 'portals', 'learning', 'live_classes', 'transport',
        'library', 'hostel', 'inventory', 'procurement', 'feeding', 'infrastructure', 'welfare', 'discipline', 'clinic', 'grants', 'alumni',
        'extracurricular', 'guidance', 'id_cards', 'website',
        // A.4
        'public.website', 'public.directory', 'public.onboarding', 'public.document_verification', 'public.transfer_status', 'website.document_portal',
    ];

    expect(array_values(array_diff($expected, Feature::query()->pluck('key')->all())))->toBe([]);
});

test('AC1: the separate entries the prompt names exist at the right level', function () {
    $level = fn (string $key) => Feature::query()->where('key', $key)->sole()->level;

    expect($level('learning'))->toBe(FeatureLevel::Module)
        ->and($level('live_classes'))->toBe(FeatureLevel::Module)
        ->and($level('grades.assessment_components'))->toBe(FeatureLevel::Submodule)
        ->and($level('grades.descriptive'))->toBe(FeatureLevel::Submodule)
        ->and($level('finance.holds'))->toBe(FeatureLevel::Capability)
        ->and($level('sms.emergency'))->toBe(FeatureLevel::Capability)
        ->and($level('results.parent_grade_change_sms'))->toBe(FeatureLevel::Capability)
        ->and($level('payroll'))->toBe(FeatureLevel::Module)
        // Financial holds are production-gated (EV-02), live classes by EV-14, recordings by EV-03.
        ->and(Feature::query()->where('key', 'finance.holds')->sole()->production_gate)->toBe('EV-02')
        ->and(Feature::query()->where('key', 'live_classes')->sole()->production_gate)->toBe('EV-14')
        ->and(Feature::query()->where('key', 'live_classes.recording')->sole()->production_gate)->toBe('EV-03');
});

test('AC1: dependencies from §21, §21.1 and §10.11.13 are stored (Live Classroom depends on Online Learning)', function () {
    $requires = fn (string $key) => FeatureDependency::query()->where('feature_key', $key)->pluck('requires_key')->all();

    expect($requires('live_classes'))->toContain('learning')
        ->and($requires('payroll'))->toContain('hr', 'finance')
        ->and($requires('procurement'))->toContain('finance', 'finance.funds', 'inventory')
        ->and($requires('id_cards'))->toContain('students', 'students.enrollment')
        ->and($requires('results.parent_grade_change_sms'))->toContain('sms')
        ->and($requires('sms'))->toContain('platform.sms')
        ->and(FeatureDependency::query()->where('source', '!=', FeatureDependency::SOURCE_CATALOG)->count())->toBe(0);
});

test('AC1: the base school record set (§29.B, D-49) is exactly the listed modules plus Enrollment (D8-2), never deactivatable', function () {
    $base = Feature::query()->where('activation_class', ActivationClass::Base->value)->pluck('key')->sort()->values()->all();

    expect($base)->toBe(collect([
        'academic_year', 'class_sponsors', 'class_subjects', 'classes', 'dashboard', 'guardians', 'hr.staff_records', 'school_configuration',
        'students', 'students.enrollment', 'subjects', 'timetable', 'users_roles',
    ])->sort()->values()->all())
        ->and(Feature::query()->where('activation_class', ActivationClass::Base->value)->where('deactivatable', true)->count())->toBe(0)
        // HR is centrally activated; only its staff records are base (§29.A.3 "C (records B)").
        ->and(Feature::query()->where('key', 'hr')->sole()->activation_class)->toBe(ActivationClass::Central);
});

test('AC1: foundations are not catalog entries (§8.7.4, §29.A.6, FEA-06)', function () {
    expect(Feature::query()->whereIn('key', array_keys(Foundations::KEYS))->count())->toBe(0)
        ->and(Feature::query()->where('key', 'like', 'foundation%')->count())->toBe(0);
});

// Decision D9-1 (docs/decisions/2026-12-01-prompt-09-decisions.md): "the prompt that builds a module moves it to pilot".
// The released entries are exactly those whose building prompt has passed; any other released entry still fails.
test('AC1: modules not yet built start "in development"; only modules whose prompt has passed are released (pilot)', function () {
    $released = ['platform.features', 'dashboard', 'platform.geography', 'governance.assignments', 'platform.tenancy', 'platform.tenant_export', 'platform.mapping',
        'school_configuration', 'users_roles', 'academic_year', 'students', 'guardians', 'admissions', 'platform.learner_identity',
        'hr.staff_records', 'classes', 'subjects', 'class_subjects', 'class_sponsors', 'students.enrollment', 'timetable',
        'platform.sms', 'sms', 'sms.emergency'];
    // Prompt 08, Prompt 09, Prompt 10 (×2), Prompt 12, Prompt 13, Prompt 14, Prompt 15 (×3), Prompt 16 (×4), Prompt 17 (×7), Prompt 18 (×3)
    expect(Feature::query()->where('release_status', '!=', ReleaseStatus::InDevelopment->value)->orderBy('key')->pluck('key')->all())->toBe(collect($released)->sort()->values()->all());
    foreach ($released as $key) {
        expect(Feature::query()->where('key', $key)->sole()->release_status)->toBe(ReleaseStatus::Pilot);
    }
});

test('AC1: every permission of the three catalogs names a catalog entry or a foundation (P07-F6)', function () {
    $unknown = array_values(array_filter(PermissionCatalog::all(), fn ($p) => ! FeatureCatalog::isKnownKey($p->featureKey)));

    expect(array_map(fn ($p) => $p->qualifiedKey(), $unknown))->toBe([]);
});

test('AC1: syncing again changes nothing and keeps a release status an administrator set', function () {
    Feature::query()->where('key', 'library')->update(['release_status' => ReleaseStatus::Pilot->value]);

    $this->artisan('features:sync')->assertSuccessful();

    expect(Feature::query()->count())->toBe(count(FeatureCatalog::all()))
        ->and(Feature::query()->where('key', 'library')->sole()->release_status)->toBe(ReleaseStatus::Pilot);
});
