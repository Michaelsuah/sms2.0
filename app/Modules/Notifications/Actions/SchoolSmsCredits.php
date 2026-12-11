<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\SmsCreditAccount;
use App\Modules\SmsCredits\Terms\EmergencyTerms;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The school's view of its own SMS credits (§12.5 school view; SMS-04): balance, emergency allowance, usage, allocation
 * history and the low-balance alert level. Read from the central ledger by the resolved school's id only; the school
 * can never change its balance (§22 "allocations platform-only").
 */
final class SchoolSmsCredits
{
    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly EmergencyTerms $terms,
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function canView(?Identity $user): bool
    {
        return $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School && $user->user_type === 'staff' && ! $user->isSuspended()
            && $user->schoolTenantId() === $this->context->tenantId() && $this->context->tenantId() !== null
            && $this->features->allows('sms', 'view') && $this->permissions->has($user, 'sms.credits_view');
    }

    /** @return array{balance: int, available: int, reserved: int, threshold: int|null, term: string|null, emergency_used: int|null, emergency_allowance: int|null, emergency_owed: int} */
    public function summary(): array
    {
        $account = $this->account();
        $balance = $this->ledger->balance($account);
        $available = $this->ledger->available($account);
        $term = $this->terms->current();
        $emergency = $term !== null ? $this->ledger->emergencyStatus($account, $term) : null;

        return ['balance' => $balance, 'available' => $available, 'reserved' => max(0, $balance - $available), 'threshold' => $account->low_balance_threshold,
            'term' => $term?->label, 'emergency_used' => $emergency['used'] ?? null, 'emergency_allowance' => $emergency['allowance'] ?? null,
            'emergency_owed' => $this->ledger->unrecoveredEmergency($account->id)];
    }

    /** @return Collection<int, LedgerEntry> allocations, adjustments, refunds and recoveries, newest first */
    public function allocationHistory(int $limit = 50): Collection
    {
        return LedgerEntry::query()->where('account_id', $this->account()->id)
            ->whereIn('entry_type', [EntryType::PlanAllocation->value, EntryType::TopupAllocation->value, EntryType::Adjustment->value, EntryType::Refund->value, EntryType::EmergencyRecovery->value])
            ->orderByDesc('occurred_at')->limit($limit)->get();
    }

    /** @return list<array{key: string, credits: int}> credits used (consumption and emergency use) grouped by module, user or day */
    public function usage(string $by, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $column = match ($by) {
            'module' => 'source_module',
            'user' => 'sender_id',
            'date' => 'day',
            default => throw new InvalidArgumentException('Unknown grouping.'),
        };
        $query = LedgerEntry::query()->where('account_id', $this->account()->id)
            ->whereIn('entry_type', [EntryType::Consumption->value, EntryType::EmergencyUse->value])
            ->where('occurred_at', '>=', $from->startOfDay())->where('occurred_at', '<=', $to->endOfDay());
        $rows = $column === 'day'
            ? $query->selectRaw('DATE(occurred_at) as k, -SUM(quantity) as credits')->groupByRaw('DATE(occurred_at)')->orderBy('k')->get()
            : $query->selectRaw("COALESCE({$column}, 'System') as k, -SUM(quantity) as credits")->groupBy($column)->orderByDesc('credits')->get();

        $rows = $rows->map(fn ($r) => ['key' => (string) $r->getAttribute('k'), 'credits' => (int) $r->getAttribute('credits')]);
        if ($by === 'user') {
            // Names live in the school's own database; the ledger holds only the sender's id.
            $names = SchoolUser::query()->whereIn('id', $rows->pluck('key')->all())->pluck('name', 'id');
            $rows = $rows->map(fn (array $r) => ['key' => $r['key'] === 'System' ? 'Automatic messages' : (string) ($names[$r['key']] ?? 'Former user'), 'credits' => $r['credits']]);
        }

        return $rows->values()->all();
    }

    /** D18-6: the school sets its own low-balance alert level (null: no alert). */
    public function setLowBalanceThreshold(?Identity $user, ?int $threshold): void
    {
        if (! $this->canView($user) || ! $this->features->allows('sms', 'write')) {
            throw new AuthorizationException('You are not permitted to change the SMS alert.');
        }
        if ($threshold !== null && ($threshold < 1 || $threshold > 1_000_000)) {
            throw new InvalidArgumentException('Enter a number of credits from 1 to 1,000,000, or leave it empty for no alert.');
        }
        $account = $this->account();
        $before = $account->low_balance_threshold;
        $account->forceFill(['low_balance_threshold' => $threshold])->save();
        $this->audit->record('sms.low_balance_threshold_set', null, before: ['threshold' => $before], after: ['threshold' => $threshold], domain: AuditDomain::School);
    }

    private function account(): SmsCreditAccount
    {
        return $this->ledger->schoolAccount($this->context->requireTenantId());
    }
}
