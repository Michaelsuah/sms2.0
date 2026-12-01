<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Support\Database\TenantModel;

/** One approver's decision on a school approval request (D-60). */
final class ApprovalDecision extends TenantModel
{
    protected $table = 'approval_decisions';

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['*'];
}
