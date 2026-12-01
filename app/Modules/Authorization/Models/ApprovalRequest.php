<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Modules\Authorization\Models\Concerns\ApprovalRequestRecord;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A school maker-checker request (D-60). Written only by ApprovalService. */
final class ApprovalRequest extends TenantModel
{
    use ApprovalRequestRecord;

    protected $table = 'approval_requests';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return HasMany<ApprovalDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(ApprovalDecision::class, 'approval_request_id');
    }
}
