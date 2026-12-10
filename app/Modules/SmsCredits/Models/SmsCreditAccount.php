<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * One school's SMS credit account, or the single AfroLandTech platform account (D18-2). The row is the lock anchor for
 * reservations (SELECT … FOR UPDATE); the balance is always SUM(ledger). cached_balance is a copy kept in the same
 * transaction and reconciled nightly (sms:reconcile).
 *
 * @property string $id
 * @property string $account_type
 * @property string|null $tenant_id
 * @property int $cached_balance
 * @property int|null $low_balance_threshold
 * @property bool $initial_allocation_pending
 * @property CarbonImmutable|null $reconciled_at
 * @property string|null $reconcile_status
 */
final class SmsCreditAccount extends CentralModel
{
    public const SCHOOL = 'school';

    public const PLATFORM = 'platform';

    protected $table = 'sms_credit_accounts';

    protected $guarded = ['*'];

    public function isPlatform(): bool
    {
        return $this->account_type === self::PLATFORM;
    }

    protected function casts(): array
    {
        return [
            'cached_balance' => 'integer',
            'low_balance_threshold' => 'integer',
            'initial_allocation_pending' => 'boolean',
            'reconciled_at' => 'immutable_datetime',
        ];
    }
}
