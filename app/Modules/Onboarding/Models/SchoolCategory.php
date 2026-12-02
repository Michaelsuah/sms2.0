<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Platform-managed school category (§8.5: Government, Private, Mission and additions; not hardcoded). Keys are permanent; an entry is deactivated, never deleted, so existing profiles keep it.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property bool $is_active
 * @property int $position
 */
final class SchoolCategory extends CentralModel
{
    protected $table = 'school_categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'position' => 'integer'];
    }

    /** @return array<string, string> id => name, active entries in order */
    public static function options(): array
    {
        return self::query()->where('is_active', true)->orderBy('position')->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @param Builder<self> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name');
    }
}
