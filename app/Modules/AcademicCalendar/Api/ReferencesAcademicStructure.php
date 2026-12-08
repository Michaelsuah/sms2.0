<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use App\Support\Database\TenantModel;

/**
 * For module models whose records point at a structure node (a period) or a final examination: attendance (Prompt 19),
 * period grades and examination grades (Prompt 20). Before such a record is inserted, or moved to another part, the target must belong to an
 * Active year, and the first such record locks the structure (§9.11.4). The insert and the lock share the caller's
 * transaction. Register the model with StructureReferences in the module's service provider.
 *
 * @mixin TenantModel
 */
trait ReferencesAcademicStructure
{
    /** The record type registered with StructureReferences, e.g. "attendance_record". */
    abstract public static function structureRecordType(): string;

    /** @return array{node: string|null, exam: string|null} the node and/or examination this record refers to */
    abstract public function structureReference(): array;

    public static function bootReferencesAcademicStructure(): void
    {
        static::creating(function (self $model) {
            if ($model->getKey() === null) {
                $model->setAttribute($model->getKeyName(), $model->newUniqueId());
            }
            $ref = $model->structureReference();
            if (($ref['node'] ?? null) === null && ($ref['exam'] ?? null) === null) {
                return;
            }
            app(StructureLock::class)->recordReference($ref['node'] ?? null, $ref['exam'] ?? null, static::structureRecordType(), (string) $model->getKey());
        });

        // A record moved to another part is a new reference: the same checks and lock apply (review C15-3). An update
        // that leaves the reference as it was (a grade corrected later, for example) is not checked again.
        static::updating(function (self $model) {
            $ref = $model->structureReference();
            $was = (clone $model)->setRawAttributes($model->getRawOriginal())->structureReference();
            if (($ref['node'] ?? null) === ($was['node'] ?? null) && ($ref['exam'] ?? null) === ($was['exam'] ?? null)) {
                return;
            }
            if (($ref['node'] ?? null) === null && ($ref['exam'] ?? null) === null) {
                return;
            }
            app(StructureLock::class)->recordReference($ref['node'] ?? null, $ref['exam'] ?? null, static::structureRecordType(), (string) $model->getKey());
        });
    }
}
