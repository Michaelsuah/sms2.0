<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Support\Database\TenantModel;

/**
 * A school department (§10.10 "positions; departments"). The code is permanent; a department no longer used is retired,
 * never deleted, because position history points at it.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 */
final class Department extends TenantModel
{
    protected $table = 'departments';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['retired_at' => 'immutable_datetime'];
    }
}
