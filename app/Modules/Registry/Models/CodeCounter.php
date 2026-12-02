<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Support\Database\CentralModel;
use LogicException;

/**
 * Per-parent sequence counter (§8.5): incremented only by CodeAllocator inside a locked transaction; never moves
 * backwards, never derived from a count, never deleted.
 *
 * @property string $id
 * @property string $scope_type
 * @property string $scope_id
 * @property int $next_value
 */
final class CodeCounter extends CentralModel
{
    protected $table = 'code_counters';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_value' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $counter) {
            if ((int) $counter->next_value < (int) $counter->getOriginal('next_value')) {
                throw new LogicException('A code counter never moves backwards (§8.5).');
            }
        });
        self::deleting(fn () => throw new LogicException('Code counters are never deleted (§8.5).'));
    }
}
