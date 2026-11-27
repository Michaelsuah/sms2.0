<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tenancy;

use App\Support\Database\TenantModel;

/**
 * A school record used only by the isolation suite. Its table is created in each test school's database by
 * Tests\Isolation\Support\Schools::provision().
 *
 * @property string $id
 * @property string $label
 */
final class IsoRecord extends TenantModel
{
    protected $table = 'iso_records';

    protected $guarded = [];
}
