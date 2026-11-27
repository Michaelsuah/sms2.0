<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Support\Database\CentralModel;

/** One approver's decision on a central approval request (D-60). */
final class CentralApprovalDecision extends CentralModel
{
    protected $table = 'central_approval_decisions';

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['*'];
}
