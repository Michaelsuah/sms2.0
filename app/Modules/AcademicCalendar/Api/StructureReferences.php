<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use InvalidArgumentException;
use LogicException;

/**
 * Registry of the module records that reference structure nodes or final examinations (§9.11.6, ADR 0020 §5).
 * A module whose records point at the structure (attendance, Prompt 19; grades and examination records, Prompt 20)
 * registers its model here in its service provider. The registry is used to:
 *   - refuse a reference from an unregistered record type (a module must declare itself before it can lock);
 *   - refuse a correction that would remove a node or examination some record still uses (§9.11.5).
 */
final class StructureReferences
{
    /** @var array<string, array{model: class-string<TenantModel>, node: string|null, exam: string|null}> */
    private array $sources = [];

    /** @param class-string<TenantModel> $model */
    public function register(string $recordType, string $model, ?string $nodeColumn, ?string $examColumn): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{2,63}$/', $recordType) !== 1 || ! is_subclass_of($model, TenantModel::class) || ($nodeColumn === null && $examColumn === null)) {
            throw new InvalidArgumentException('A structure reference source needs a record type, a school model and at least one column.');
        }
        $source = ['model' => $model, 'node' => $nodeColumn, 'exam' => $examColumn];
        // Registering again is allowed only with the same declaration; a second model under one type is refused
        // (review S15-7), so a module can never hide another module's references.
        if (isset($this->sources[$recordType]) && $this->sources[$recordType] !== $source) {
            throw new LogicException("Record type [{$recordType}] is already registered for another model or columns.");
        }
        $this->sources[$recordType] = $source;
    }

    public function requireRegistered(string $recordType): void
    {
        if (! isset($this->sources[$recordType])) {
            throw new LogicException("Record type [{$recordType}] must be registered with StructureReferences before it references the structure.");
        }
    }

    /**
     * @param  list<string>  $nodeIds
     * @param  list<string>  $examIds
     * @return list<string> record types that use any of them
     */
    public function usedBy(array $nodeIds, array $examIds): array
    {
        $used = [];
        foreach ($this->sources as $type => $s) {
            $q = $s['model']::query();
            // A soft-deleted record still references the part (it may be restored): count it (review S15-7).
            if (in_array(SoftDeletes::class, class_uses_recursive($s['model']), true)) {
                $q->withoutGlobalScope(SoftDeletingScope::class);
            }
            $any = false;
            if ($s['node'] !== null && $nodeIds !== []) {
                $q->orWhereIn($s['node'], $nodeIds);
                $any = true;
            }
            if ($s['exam'] !== null && $examIds !== []) {
                $q->orWhereIn($s['exam'], $examIds);
                $any = true;
            }
            if ($any && $q->exists()) {
                $used[] = $type;
            }
        }

        return $used;
    }
}
