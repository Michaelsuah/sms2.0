<?php

declare(strict_types=1);

namespace App\Modules\Subjects\Models;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\LevelRef;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * One subject of the school's catalog (§10.3 Subject Management; CLS-01). The code is permanent and is the
 * subject_ref that curriculum versions use (P15-F4). Core or optional status is NOT a property of the subject: it lives
 * in the curriculum version (Prompt 15) and the promotion rules (Prompt 22).
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property CarbonImmutable|null $retired_at
 */
final class Subject extends TenantModel
{
    protected $table = 'subjects';

    /** @var list<string> */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        self::updating(function (self $subject) {
            if ($subject->isDirty('code')) {
                throw new LogicException('A subject code is permanent.');
            }
        });
    }

    /**
     * Ids of the academic levels this subject can be taught at (this module's subject_academic_levels table).
     *
     * @return list<string>
     */
    public function levelIds(): array
    {
        return DB::connection('tenant')->table('subject_academic_levels')->where('subject_id', $this->id)
            ->pluck('academic_level_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /** @return list<string> names of those levels in the school's order, read through the AcademicCalendar API */
    public function levelNames(): array
    {
        $ids = $this->levelIds();

        return array_values(array_map(fn (LevelRef $l) => $l->name, array_filter(app(AcademicCalendar::class)->levels(true), fn (LevelRef $l) => in_array($l->id, $ids, true))));
    }

    /** @param list<string> $levelIds */
    public function syncLevels(array $levelIds): void
    {
        $db = DB::connection('tenant');
        $db->table('subject_academic_levels')->where('subject_id', $this->id)->whereNotIn('academic_level_id', $levelIds === [] ? [''] : $levelIds)->delete();
        $db->table('subject_academic_levels')->insertOrIgnore(array_map(fn (string $id) => ['subject_id' => $this->id, 'academic_level_id' => $id], $levelIds));
    }

    public function label(): string
    {
        return $this->name.' ('.$this->code.')';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['retired_at' => 'immutable_datetime'];
    }
}
