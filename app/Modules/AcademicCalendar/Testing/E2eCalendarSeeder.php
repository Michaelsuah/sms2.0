<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Testing;

use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Test stack only (make e2e, after Database\Seeders\E2eIdentitySeeder): the academic year and level of the e2e school
 * that the Prompt 17 Phase 1 exit journey (tests/e2e/phase1-exit.spec.ts) builds its classes in. Kept in this module
 * because only the AcademicCalendar module writes its own tables (§9.11.6, ACS-06). The year screens are Prompt 15's own
 * journey (tests/e2e/academic-structure.spec.ts, years from 2030 onwards), so this year never overlaps them.
 */
final class E2eCalendarSeeder extends Seeder
{
    public function run(TenantDatabaseResolver $resolver): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The e2e seeders never run in production.');
        }
        $tenant = Tenant::findByKey('e2e-school') ?? throw new RuntimeException('Run E2eIdentitySeeder first: the e2e school does not exist.');

        $resolver->run($tenant, ResolutionPurpose::Provisioning, function () {
            if (! AcademicYear::query()->where('label', 'E2E current year')->exists()) {
                (new AcademicYear)->forceFill(['label' => 'E2E current year', 'starts_on' => CarbonImmutable::today()->subMonths(3)->toDateString(),
                    'ends_on' => CarbonImmutable::today()->addMonths(9)->toDateString(), 'status' => AcademicYearStatus::Draft])->save();
            }
            if (! AcademicLevel::query()->where('name', 'E2E Senior High')->exists()) {
                (new AcademicLevel)->forceFill(['catalog_key' => 'sss', 'name' => 'E2E Senior High', 'grading_model' => 'numeric', 'position' => 90])->save();
            }
        });
    }
}
