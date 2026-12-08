<?php

declare(strict_types=1);

namespace Tests\Fixtures\AcademicCalendar;

use App\Modules\AcademicCalendar\Actions\AcademicLevels;
use App\Modules\AcademicCalendar\Actions\AcademicStructures;
use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Api\StructureReferences;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\AcademicCalendar\Structure\StructureExamples;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;

/** Prompt 15 test helpers. Everything goes through the real services, inside the given school. */
final class Academic
{
    public const FEATURES = ['academic_year', 'school_configuration', 'users_roles'];

    /** A provisioned school with the Prompt 15 features usable. */
    public static function school(string $label): Tenant
    {
        Features::catalog();
        $tenant = Identities::school($label);
        Features::enable($tenant, ...self::FEATURES);

        return $tenant;
    }

    public static function admin(Tenant $tenant, array $attributes = []): SchoolUser
    {
        return Identities::schoolUser($tenant, $attributes, ['school_administrator' => 100]);
    }

    public static function principal(Tenant $tenant): SchoolUser
    {
        return Identities::schoolUser($tenant, [], ['principal' => null]);
    }

    public static function level(SchoolUser $actor, string $key = 'sss', ?string $name = null, string $model = 'numeric'): AcademicLevel
    {
        return app(AcademicLevels::class)->add($actor, $key, $name ?? ucfirst($key).' '.substr(bin2hex(random_bytes(2)), 0, 4), $model);
    }

    public static function year(SchoolUser $actor, string $label = '2026/2027', string $from = '2026-09-01', string $to = '2027-07-31'): AcademicYear
    {
        return app(AcademicYears::class)->create($actor, $label, $from, $to);
    }

    /**
     * A structure of $year for $levels built from a §9.11.1 example key or a definition array.
     *
     * @param  list<AcademicLevel>  $levels
     * @param  string|array<string, mixed>  $shape
     */
    public static function structure(SchoolUser $actor, AcademicYear $year, array $levels, string|array $shape = 'semester_periods', string $name = 'Main structure'): AcademicStructure
    {
        $structure = app(AcademicStructures::class)->create($actor, $year, $name, array_map(fn (AcademicLevel $l) => $l->id, $levels));
        $definition = is_string($shape) ? StructureExamples::definition($shape) : StructureDefinition::fromArray($shape);
        app(AcademicStructures::class)->build($actor, $structure, $definition);

        return $structure->refresh();
    }

    /** Creates the TEST-ONLY referencing table in the resolved school and registers it (idempotent). */
    public static function referencingTable(): void
    {
        if (! Schema::connection('tenant')->hasTable('p15_reference_stubs')) {
            Schema::connection('tenant')->create('p15_reference_stubs', function (Blueprint $t) {
                $t->ulid('id')->primary();
                $t->char('structure_node_id', 26)->nullable();
                $t->char('final_examination_id', 26)->nullable();
                $t->timestamps();
            });
        }
        app(StructureReferences::class)->register(AttendanceStub::structureRecordType(), AttendanceStub::class, 'structure_node_id', 'final_examination_id');
    }

    /** Records one referencing row (as attendance or a grade would in Prompts 19/20). */
    public static function reference(?string $nodeId, ?string $examId = null): AttendanceStub
    {
        self::referencingTable();

        return AttendanceStub::query()->create(['structure_node_id' => $nodeId, 'final_examination_id' => $examId]);
    }
}
