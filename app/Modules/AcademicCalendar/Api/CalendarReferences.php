<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Registry of the school tables, owned by other modules, that hold an academic year or academic level id (§9.11.6,
 * ADR 0020 §5, ADR 0022 §2). Other modules never name this module's tables, so they cannot put a foreign key on them;
 * they register here instead, in their service provider, and this module asks the registry before it deletes a year
 * or a level:
 *   - a Draft year used by any registered table is not deleted (AcademicYears::delete refuses);
 *   - a level used by any registered table is retired, never deleted (AcademicLevels::retire).
 */
final class CalendarReferences
{
    /** @var array<string, array{table: string, year: string|null, level: string|null}> */
    private array $sources = [];

    public function register(string $recordType, string $table, ?string $yearColumn, ?string $levelColumn): void
    {
        foreach ([$recordType, $table, $yearColumn ?? 'x_id', $levelColumn ?? 'x_id'] as $name) {
            if (preg_match('/^[a-z][a-z0-9_]{2,63}$/', $name) !== 1) {
                throw new InvalidArgumentException('A calendar reference source needs a record type, a table and plain column names.');
            }
        }
        if ($yearColumn === null && $levelColumn === null) {
            throw new InvalidArgumentException('A calendar reference source needs a year column, a level column or both.');
        }
        $source = ['table' => $table, 'year' => $yearColumn, 'level' => $levelColumn];
        if (isset($this->sources[$recordType]) && $this->sources[$recordType] !== $source) {
            throw new LogicException("Record type [{$recordType}] is already registered for another table or columns.");
        }
        $this->sources[$recordType] = $source;
    }

    /** @return list<string> record types that hold the year */
    public function yearUsedBy(string $yearId): array
    {
        return $this->usedBy('year', $yearId);
    }

    /** @return list<string> record types that hold the level */
    public function levelUsedBy(string $levelId): array
    {
        return $this->usedBy('level', $levelId);
    }

    /** @return list<string> */
    public function recordTypes(): array
    {
        return array_keys($this->sources);
    }

    /** @return list<string> */
    private function usedBy(string $kind, string $id): array
    {
        $used = [];
        foreach ($this->sources as $type => $s) {
            if ($s[$kind] !== null && DB::connection('tenant')->table($s['table'])->where($s[$kind], $id)->exists()) {
                $used[] = $type;
            }
        }

        return $used;
    }
}
