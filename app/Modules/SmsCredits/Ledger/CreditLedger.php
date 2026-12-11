<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Ledger;

use App\Modules\SmsCredits\Events\EmergencyCreditsUsed;
use App\Modules\SmsCredits\Events\LowBalanceReached;
use App\Modules\SmsCredits\Events\PlatformBalanceNegative;
use App\Modules\SmsCredits\Models\Billing;
use App\Modules\SmsCredits\Models\EmergencyAllowance;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\SmsCredits\Models\SmsCreditAccount;
use App\Modules\SmsCredits\Support\SmsSettings;
use App\Modules\SmsCredits\Terms\Term;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;

/**
 * The central SMS credit ledger (SMS-01–SMS-04, §12.5, D-29–D-31; ADR 0023 §2–§5). The only code that writes
 * sms_credit_ledger and sms_reservations.
 *
 * Every change to an account happens in one central transaction holding that account's row lock (SELECT … FOR UPDATE),
 * so parallel queue workers and parallel senders are serialised per account and can never overspend:
 *
 *   available = SUM(ledger)  −  ordinary part of every open reservation
 *
 * A send reserves segments × recipients before it is queued (SMS-02). Settlement turns the part the provider accepted
 * into consumption (and emergency_use for the part beyond the ordinary balance, D-31) and releases the rest: a message
 * rejected before the provider accepted it never costs a credit (D-30 automatic refund, ADR 0023 §3). Credits never
 * expire (D-29): nothing here removes credits by date.
 *
 * Authorization is the caller's: platform allocations go through SmsCreditAdministration (sms.allocate), reservations
 * through the Notification Engine (sms.send / sms.send_bulk / sms.emergency).
 */
final class CreditLedger
{
    public function __construct(private readonly SmsSettings $settings) {}

    public function schoolAccount(string $tenantId): SmsCreditAccount
    {
        return $this->account(SmsCreditAccount::SCHOOL, $tenantId);
    }

    /** The single platform account, created by the migration (D18-2). */
    public function platformAccount(): SmsCreditAccount
    {
        return SmsCreditAccount::query()->where('account_type', SmsCreditAccount::PLATFORM)->orderBy('created_at')->firstOrFail();
    }

    public function accountFor(Billing $billing, ?string $tenantId): SmsCreditAccount
    {
        return $billing->usesPlatformAccount() ? $this->platformAccount() : $this->schoolAccount((string) $tenantId);
    }

    /** The balance: always the sum of the entries (§12.5). */
    public function balance(SmsCreditAccount $account): int
    {
        return (int) LedgerEntry::query()->where('account_id', $account->id)->sum('quantity');
    }

    /** What a new ordinary send may use now (no lock: for display; reserve() decides under the lock). */
    public function available(SmsCreditAccount $account): int
    {
        return $this->balance($account) - $this->openOrdinary($account->id);
    }

    /**
     * The D-31 allowance of a term for display: allowance, credits used (recorded), still reserved, remaining.
     *
     * @return array{allowance: int, used: int, reserved: int, remaining: int}
     */
    public function emergencyStatus(SmsCreditAccount $account, Term $term): array
    {
        $allowance = EmergencyAllowance::query()->where('account_id', $account->id)->where('term_key', $term->key)->value('allowance_credits');
        $allowance = $allowance !== null ? (int) $allowance : $this->settings->get(SmsSettings::EMERGENCY_ALLOWANCE);
        $used = $this->emergencyUsed($account->id, $term->key);
        $reserved = $this->openEmergency($account->id, $term->key);

        return ['allowance' => $allowance, 'used' => $used, 'reserved' => $reserved, 'remaining' => max(0, $allowance - $used - $reserved)];
    }

    /**
     * Holds the cost of one message (SMS-02). Ordinary sends need the whole cost available. An Emergency SMS uses the
     * ordinary balance first and the rest of its cost from the term's emergency allowance (D-31). Security SMS (D6-3,
     * D18-2) is never refused. Throws InsufficientCredits, in which case nothing is held and nothing may be queued.
     */
    public function reserve(ReservationRequest $request): Reservation
    {
        $account = $this->accountFor($request->billing, $request->tenantId);

        return $this->locked($account, function (SmsCreditAccount $account) use ($request) {
            $available = (int) $account->cached_balance - $this->openOrdinary($account->id);
            $ordinary = $request->cost;
            $emergency = 0;

            if ($request->billing === Billing::PlatformSecurity) {
                $ordinary = $request->cost;
            } elseif ($request->cost > $available) {
                if (! $request->emergency) {
                    throw new InsufficientCredits($request->cost, $available, InsufficientCredits::BALANCE);
                }
                if ($request->term === null) {
                    throw new InsufficientCredits($request->cost, $available, InsufficientCredits::NO_TERM);
                }
                $ordinary = max(0, $available);
                $emergency = $request->cost - $ordinary;
                $allowance = $this->allowanceFor($account, $request->term);
                $remaining = $allowance - $this->emergencyUsed($account->id, $request->term->key) - $this->openEmergency($account->id, $request->term->key);
                if ($emergency > $remaining) {
                    throw new InsufficientCredits($request->cost, $available, InsufficientCredits::ALLOWANCE, max(0, $remaining));
                }
            }

            $reservation = new Reservation;
            $reservation->forceFill([
                'account_id' => $account->id,
                'tenant_id' => $request->tenantId,
                'message_ref' => $request->messageRef,
                'billing' => $request->billing->value,
                'source_module' => $request->sourceModule,
                'sender_id' => $request->senderId,
                'emergency' => $request->emergency,
                'term_key' => $request->emergency ? $request->term?->key : null,
                'reserved_quantity' => $request->cost,
                'emergency_quantity' => $emergency,
                'status' => Reservation::OPEN,
                'scheduled_for' => $request->scheduledFor,
            ])->save();

            return $reservation;
        });
    }

    /**
     * Records the provider's answer for part of a message (ADR 0023 §3): $accepted credits become consumption (the
     * ordinary part first, then emergency_use), $released credits go back (the emergency part first, so the negative
     * balance is as small as possible). When nothing is left outstanding the reservation is settled. Idempotent per
     * call site: the engine settles each recipient delivery exactly once.
     */
    public function settle(string $reservationId, int $accepted, int $released, ?CarbonImmutable $at = null): Reservation
    {
        if ($accepted < 0 || $released < 0) {
            throw new LogicException('Settlement quantities are never negative.');
        }

        return $this->settleLocked($reservationId, $accepted, $released, $at);
    }

    /** Releases everything a reservation still holds (a cancelled scheduled send, D18-5; a stale reservation), under the lock. */
    public function releaseAll(string $reservationId): Reservation
    {
        return $this->settleLocked($reservationId, 0, null, null);
    }

    /** @param int|null $released null: whatever the reservation still holds, read under the lock */
    private function settleLocked(string $reservationId, int $accepted, ?int $released, ?CarbonImmutable $at): Reservation
    {
        $reservation = Reservation::query()->findOrFail($reservationId);
        $account = SmsCreditAccount::query()->findOrFail($reservation->account_id);

        return $this->locked($account, function (SmsCreditAccount $account) use ($reservationId, $accepted, $released, $at) {
            $reservation = Reservation::query()->whereKey($reservationId)->lockForUpdate()->firstOrFail();
            $released ??= max(0, $reservation->outstanding() - $accepted);
            if ($accepted === 0 && $released === 0) {
                return $reservation;
            }
            if ($accepted + $released > $reservation->outstanding()) {
                throw new LogicException('Settling more credits than the reservation still holds.');
            }
            $at ??= CarbonImmutable::now();

            $emergencyLeft = $reservation->emergencyOutstanding();
            $releaseEmergency = min($released, $emergencyLeft);
            $emergencyLeft -= $releaseEmergency;
            $ordinaryLeft = $reservation->outstanding() - $released - $emergencyLeft;
            $consumeOrdinary = min($accepted, max(0, $ordinaryLeft));
            $consumeEmergency = $accepted - $consumeOrdinary;

            $reservation->forceFill([
                'consumed_quantity' => $reservation->consumed_quantity + $accepted,
                'released_quantity' => $reservation->released_quantity + $released,
                'emergency_consumed' => $reservation->emergency_consumed + $consumeEmergency,
                'emergency_released' => $reservation->emergency_released + $releaseEmergency,
            ]);
            if ($reservation->outstanding() === 0) {
                $reservation->forceFill(['status' => Reservation::SETTLED, 'settled_at' => $at]);
            }
            $reservation->save();

            $actor = $reservation->sender_id !== null ? new LedgerActor('school', $reservation->sender_id, 'Sender') : LedgerActor::system('Notification Engine');
            $common = ['source_module' => $reservation->source_module, 'billing' => $reservation->billing, 'message_ref' => $reservation->message_ref,
                'reservation_id' => $reservation->id, 'sender_id' => $reservation->sender_id];
            if ($consumeOrdinary > 0) {
                $this->append($account, EntryType::Consumption, -$consumeOrdinary, $actor, $common, $at);
            }
            if ($consumeEmergency > 0) {
                $this->append($account, EntryType::EmergencyUse, -$consumeEmergency, $actor, [...$common, 'term_key' => $reservation->term_key], $at);
                $this->emergencyUsedEvent($account, $reservation, $consumeEmergency);
            }
            if ($accepted > 0) {
                $this->balanceEvents($account);
            }

            return $reservation;
        });
    }

    /**
     * A plan or top-up allocation (§12.5; manual until Prompt 26, D18-4). When the balance is negative after Emergency
     * SMS, an emergency_recovery entry records how much of this allocation covered it; any remainder carries forward
     * to later allocations (D-31). The recovery entry moves no credits itself (quantity 0): the allocation already
     * raised the balance, so the balance stays the plain sum of the entries.
     *
     * @param  array{reason?: string|null, reference?: string|null, agreed_amount?: string|null, agreed_currency?: string|null}  $details
     * @return array{allocation: LedgerEntry, recovery: LedgerEntry|null}
     */
    public function allocate(SmsCreditAccount $account, EntryType $type, int $quantity, LedgerActor $actor, array $details = []): array
    {
        if (! $type->isAllocation()) {
            throw new LogicException('Only plan and top-up allocations are allocations.');
        }
        if ($quantity < 1) {
            throw new LedgerRefused('An allocation adds at least one credit.');
        }

        return $this->locked($account, function (SmsCreditAccount $account) use ($type, $quantity, $actor, $details) {
            $before = (int) $account->cached_balance;
            $allocation = $this->append($account, $type, $quantity, $actor, [
                'reason' => $details['reason'] ?? null, 'reference' => $details['reference'] ?? null,
                'agreed_amount' => $details['agreed_amount'] ?? null, 'agreed_currency' => $details['agreed_currency'] ?? null,
            ]);
            $recovery = null;
            $debt = $this->unrecoveredEmergency($account->id);
            if ($before < 0 && $debt > 0) {
                $recovered = min($quantity, -$before, $debt);
                $recovery = $this->append($account, EntryType::EmergencyRecovery, 0, LedgerActor::system('Emergency recovery'), [
                    'recovered_quantity' => $recovered, 'related_entry_id' => $allocation->id,
                    'reason' => $recovered < $debt ? 'Partly recovered; '.($debt - $recovered).' credits carry forward to the next allocation (D-31).' : 'Fully recovered (D-31).',
                ]);
            }
            if ($account->initial_allocation_pending) {
                $account->forceFill(['initial_allocation_pending' => false])->save();
            }

            return ['allocation' => $allocation, 'recovery' => $recovery];
        });
    }

    /**
     * An authorized correction, goodwill credit or reversal (§12.5: "a reason is mandatory"). A negative adjustment
     * never takes credits that are already held for messages being sent.
     */
    public function adjust(SmsCreditAccount $account, int $quantity, LedgerActor $actor, string $reason): LedgerEntry
    {
        if ($quantity === 0) {
            throw new LedgerRefused('An adjustment changes the balance by at least one credit.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new LedgerRefused('Give the reason for the adjustment (at least 5 characters).');
        }

        return $this->locked($account, function (SmsCreditAccount $account) use ($quantity, $actor, $reason) {
            if ($quantity < 0 && (int) $account->cached_balance - $this->openOrdinary($account->id) + $quantity < 0) {
                throw new LedgerRefused('This would take back credits the school does not have available. Reduce the adjustment.');
            }

            return $this->append($account, EntryType::Adjustment, $quantity, $actor, ['reason' => trim($reason)]);
        });
    }

    /**
     * D-30 refund of a message the provider accepted and then reported undelivered: automatic only once the Orange
     * agreement confirms AfroLandTech is not charged (EV-10, config alt.sms.refund_undelivered_after_acceptance).
     * Until then nothing is refunded and the message is listed for a goodwill adjustment.
     */
    public function refundUndelivered(SmsCreditAccount $account, int $quantity, string $messageRef, string $sourceModule): ?LedgerEntry
    {
        if (! config('alt.sms.refund_undelivered_after_acceptance') || $quantity < 1) {
            return null;
        }

        return $this->locked($account, fn (SmsCreditAccount $account) => $this->append($account, EntryType::Refund, $quantity, LedgerActor::system('Delivery report'), [
            'message_ref' => $messageRef, 'source_module' => $sourceModule, 'reason' => 'Undelivered after acceptance; not charged by the provider (D-30).',
        ]));
    }

    /** Recomputes the cached balance from the entries (nightly, sms:reconcile). Returns true when it already matched. */
    public function reconcile(SmsCreditAccount $account): bool
    {
        return $this->locked($account, function (SmsCreditAccount $account) {
            $sum = $this->balance($account);
            $ok = $sum === (int) $account->cached_balance;
            $account->forceFill(['cached_balance' => $sum, 'reconciled_at' => CarbonImmutable::now(), 'reconcile_status' => $ok ? 'ok' : 'mismatch'])->save();

            return $ok;
        });
    }

    /** Outstanding emergency use not yet covered by recoveries: what the next allocations still have to recover. */
    public function unrecoveredEmergency(string $accountId): int
    {
        $used = -(int) LedgerEntry::query()->where('account_id', $accountId)->where('entry_type', EntryType::EmergencyUse)->sum('quantity');
        $recovered = (int) LedgerEntry::query()->where('account_id', $accountId)->where('entry_type', EntryType::EmergencyRecovery)->sum('recovered_quantity');

        return max(0, $used - $recovered);
    }

    /**
     * @template T
     *
     * @param  \Closure(SmsCreditAccount): T  $work
     * @return T
     */
    private function locked(SmsCreditAccount $account, \Closure $work): mixed
    {
        return $this->central()->transaction(function () use ($account, $work) {
            $locked = SmsCreditAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            return $work($locked);
        }, 3);
    }

    /** @param array<string, mixed> $attributes */
    private function append(SmsCreditAccount $account, EntryType $type, int $quantity, LedgerActor $actor, array $attributes = [], ?CarbonImmutable $at = null): LedgerEntry
    {
        $now = CarbonImmutable::now();
        $entry = new LedgerEntry;
        $entry->forceFill([...$attributes,
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
            'entry_type' => $type,
            'quantity' => $quantity,
            'actor_type' => $actor->type,
            'actor_display' => $actor->display,
            'sender_id' => $attributes['sender_id'] ?? ($actor->type === 'system' ? null : $actor->id),
            'occurred_at' => $at ?? $now,
            'created_at' => $now,
        ])->save();

        if ($quantity !== 0) {
            $account->forceFill(['cached_balance' => (int) $account->cached_balance + $quantity])->save();
        }

        return $entry;
    }

    private function allowanceFor(SmsCreditAccount $account, Term $term): int
    {
        $row = EmergencyAllowance::query()->where('account_id', $account->id)->where('term_key', $term->key)->first();
        if ($row === null) {
            $row = new EmergencyAllowance;
            $row->forceFill([
                'account_id' => $account->id, 'tenant_id' => $account->tenant_id, 'term_key' => $term->key, 'term_label' => $term->label,
                'starts_on' => $term->startsOn, 'ends_on' => $term->endsOn,
                'allowance_credits' => $this->settings->get(SmsSettings::EMERGENCY_ALLOWANCE),
            ])->save();
        }

        return $row->allowance_credits;
    }

    private function openOrdinary(string $accountId): int
    {
        return (int) Reservation::query()->where('account_id', $accountId)->where('status', Reservation::OPEN)
            ->sum(DB::raw('(reserved_quantity - consumed_quantity - released_quantity) - (emergency_quantity - emergency_consumed - emergency_released)'));
    }

    private function openEmergency(string $accountId, string $termKey): int
    {
        return (int) Reservation::query()->where('account_id', $accountId)->where('status', Reservation::OPEN)->where('term_key', $termKey)
            ->sum(DB::raw('emergency_quantity - emergency_consumed - emergency_released'));
    }

    private function emergencyUsed(string $accountId, string $termKey): int
    {
        return -(int) LedgerEntry::query()->where('account_id', $accountId)->where('term_key', $termKey)
            ->where('entry_type', EntryType::EmergencyUse)->sum('quantity');
    }

    private function emergencyUsedEvent(SmsCreditAccount $account, Reservation $reservation, int $quantity): void
    {
        $termKey = (string) $reservation->term_key;
        $allowance = EmergencyAllowance::query()->where('account_id', $account->id)->where('term_key', $termKey)->first();
        Event::dispatch(new EmergencyCreditsUsed((string) $account->tenant_id, $quantity, $termKey, (string) $allowance?->term_label,
            $this->emergencyUsed($account->id, $termKey), (int) $allowance?->allowance_credits, (int) $account->cached_balance,
            $reservation->sender_id, $reservation->message_ref));
    }

    private function balanceEvents(SmsCreditAccount $account): void
    {
        $balance = (int) $account->cached_balance;
        if ($account->isPlatform()) {
            if ($balance < 0) {
                Event::dispatch(new PlatformBalanceNegative($balance));
            }

            return;
        }
        if ($account->low_balance_threshold !== null && $balance <= $account->low_balance_threshold) {
            Event::dispatch(new LowBalanceReached((string) $account->tenant_id, $balance, $account->low_balance_threshold));
        }
    }

    private function account(string $type, string $tenantId): SmsCreditAccount
    {
        $query = SmsCreditAccount::query()->where('account_type', $type)->where('tenant_id', $tenantId);
        $existing = $query->first();
        if ($existing !== null) {
            return $existing;
        }
        try {
            $account = new SmsCreditAccount;
            $account->forceFill(['account_type' => $type, 'tenant_id' => $tenantId, 'cached_balance' => 0])->save();

            return $account;
        } catch (UniqueConstraintViolationException) {
            return $query->firstOrFail();
        }
    }

    private function central(): Connection
    {
        return DB::connection('central');
    }
}
