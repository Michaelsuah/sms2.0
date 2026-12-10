<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Support\Database\TenantModel;

/**
 * The counter behind one employee number frame (ADR 0022 §2). next_value only ever increases, so a number is never
 * issued twice, even after the person leaves or the school changes its pattern and back.
 *
 * @property string $frame
 * @property int $next_value
 */
final class EmployeeNumberCounter extends TenantModel
{
    protected $table = 'employee_number_counters';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['next_value' => 'integer'];
    }
}
