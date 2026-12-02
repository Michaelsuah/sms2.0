<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use LogicException;

/**
 * Codes are permanent (§8.5): once a record is saved, its code, its sequence and its parent (the code prefix) can
 * never change, and the record can never be deleted (a deactivated record keeps its code). Enforced on the model so
 * no code path can update or delete them; the CHECK constraints in the migration guard the format.
 */
trait PermanentCode
{
    /** @return list<string> attributes that are fixed once the record exists */
    abstract protected static function permanentAttributes(): array;

    public static function bootPermanentCode(): void
    {
        static::updating(function (self $model) {
            foreach (static::permanentAttributes() as $attribute) {
                if ($model->isDirty($attribute)) {
                    throw new LogicException("A registry {$attribute} is permanent and can never be changed (§8.5).");
                }
            }
        });

        static::deleting(function () {
            throw new LogicException('Registry records are never deleted; deactivate them instead (§8.5).');
        });
    }
}
