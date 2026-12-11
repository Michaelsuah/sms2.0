<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Api;

use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\LedgerEntry;

/**
 * What other modules may ask of the SMS credit ledger (ADR 0004 module boundaries). Provisioning opens the school's
 * account and lists it for its first allocation (D18-4, P12-F3); the platform school pages show real usage (P12-F5).
 */
final class SmsAccounts
{
    public function __construct(private readonly CreditLedger $ledger) {}

    /** Opens the school's account (idempotent) and lists it as "initial allocation pending" until its first allocation. */
    public function openForNewSchool(string $tenantId): void
    {
        $account = $this->ledger->schoolAccount($tenantId);
        if (! LedgerEntry::query()->where('account_id', $account->id)->exists() && ! $account->initial_allocation_pending) {
            $account->forceFill(['initial_allocation_pending' => true])->save();
        }
    }

    /** @return array{balance: int, used_30_days: int, pending_initial: bool} */
    public function summary(string $tenantId): array
    {
        $account = $this->ledger->schoolAccount($tenantId);
        $used = -1 * (int) LedgerEntry::query()->where('account_id', $account->id)->whereIn('entry_type', ['consumption', 'emergency_use'])
            ->where('occurred_at', '>=', now()->subDays(30))->sum('quantity');

        return ['balance' => $this->ledger->balance($account), 'used_30_days' => $used, 'pending_initial' => (bool) $account->initial_allocation_pending];
    }
}
