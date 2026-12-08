<?php

declare(strict_types=1);

namespace Tests\Fixtures\AcademicCalendar;

use App\Modules\AcademicCalendar\Api\ReferencesAcademicStructure;
use App\Support\Database\TenantModel;

/**
 * TEST-ONLY stand-in for a module record that references the structure (Prompt 15 §12 "simulate with a test-only
 * model"): an attendance or grade row pointing at a period, or an examination record pointing at a final examination.
 * Its table is created in the test school by Academic::referencingTable(). The real records arrive in Prompts 19/20.
 *
 * @property string $id
 * @property string|null $structure_node_id
 * @property string|null $final_examination_id
 */
final class AttendanceStub extends TenantModel
{
    use ReferencesAcademicStructure;

    protected $table = 'p15_reference_stubs';

    protected $guarded = [];

    public static function structureRecordType(): string
    {
        return 'test_reference_record';
    }

    public function structureReference(): array
    {
        return ['node' => $this->structure_node_id, 'exam' => $this->final_examination_id];
    }
}
