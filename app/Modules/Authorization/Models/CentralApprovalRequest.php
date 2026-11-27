<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Modules\Authorization\Models\Concerns\ApprovalRequestRecord;
use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A central (platform) maker-checker request (D-60). Written only by ApprovalService. */
final class CentralApprovalRequest extends CentralModel
{
    use ApprovalRequestRecord;

    protected $table = 'central_approval_requests';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return HasMany<CentralApprovalDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(CentralApprovalDecision::class, 'approval_request_id');
    }
}
