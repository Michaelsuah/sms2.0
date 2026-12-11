<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Admin;

use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\SmsCreditAccount;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The read side of the platform SMS credits console (§12.5 platform view; SMS-04): balances and consumption by county,
 * district, module and date; reconciliation against capacity bought. Central data only: quantities, school codes and
 * names from the registry. No message content and no phone number is ever read here (§9.2.1).
 */
final class SmsCreditReports
{
    private const USED = "('consumption','emergency_use')";

    public function __construct(private readonly CreditLedger $ledger) {}

    /**
     * One row per school with a tenant: code, name, county, district, balance (the ledger sum), use in the last 30 days,
     * whether its first allocation is still to be entered (D18-4: opened at provisioning, or never allocated at all).
     *
     * @param  array{county?: string, district?: string, search?: string, pending?: bool}  $filters
     */
    public function balances(array $filters, int $perPage = 50): LengthAwarePaginator
    {
        $since = CarbonImmutable::now()->subDays(30);

        return $this->schools($filters)
            ->leftJoin('sms_credit_accounts as a', fn ($j) => $j->on('a.tenant_id', '=', 't.id')->where('a.account_type', SmsCreditAccount::SCHOOL))
            ->select(['t.id as tenant_id', 't.status as tenant_status', 's.code', 's.name', 'c.name as county', 'd.name as district', 'a.id as account_id', 'a.low_balance_threshold'])
            ->selectRaw('COALESCE((SELECT SUM(l.quantity) FROM sms_credit_ledger l WHERE l.account_id = a.id), 0) as balance')
            ->selectRaw('COALESCE((SELECT -SUM(l.quantity) FROM sms_credit_ledger l WHERE l.account_id = a.id AND l.entry_type IN '.self::USED.' AND l.occurred_at >= ?), 0) as used_30', [$since])
            ->selectRaw("(a.id IS NULL OR a.initial_allocation_pending = 1 OR NOT EXISTS (SELECT 1 FROM sms_credit_ledger l WHERE l.account_id = a.id AND l.entry_type IN ('plan_allocation','topup_allocation'))) as pending_initial")
            ->when($filters['pending'] ?? false, fn (Builder $q) => $q->havingRaw('pending_initial = 1'))
            ->orderBy('s.name')->paginate($perPage);
    }

    /**
     * Credits used, grouped by module, county, district or day, in a date range (D-30: only what was charged).
     *
     * @param  array{county?: string, district?: string, search?: string}  $filters
     * @return list<array{key: string, credits: int, messages: int}>
     */
    public function usage(string $by, CarbonImmutable $from, CarbonImmutable $to, array $filters = []): array
    {
        $group = match ($by) {
            'module' => 'l.source_module',
            'county' => 'c.name',
            'district' => 'd.name',
            'date' => 'DATE(l.occurred_at)',
            default => throw new InvalidArgumentException('Unknown grouping.'),
        };
        $rows = $this->schools($filters)
            ->join('sms_credit_accounts as a', fn ($j) => $j->on('a.tenant_id', '=', 't.id')->where('a.account_type', SmsCreditAccount::SCHOOL))
            ->join('sms_credit_ledger as l', 'l.account_id', '=', 'a.id')
            ->whereRaw('l.entry_type IN '.self::USED)->where('l.occurred_at', '>=', $from)->where('l.occurred_at', '<=', $to)
            ->selectRaw("COALESCE({$group}, 'unknown') as k, -SUM(l.quantity) as credits, COUNT(DISTINCT l.message_ref) as messages")
            ->groupByRaw($group)->orderByRaw($by === 'date' ? 'k' : 'credits desc')->limit(500)->get();

        return $rows->map(fn ($r) => ['key' => (string) $r->k, 'credits' => (int) $r->credits, 'messages' => (int) $r->messages])->all();
    }

    /**
     * Reconciliation (§12.5 "reconciliation against capacity purchased"): what AfroLandTech bought, what it allocated to
     * schools and to itself, what was used, and the difference. Purchased minus allocated is what is still unallocated.
     *
     * @return array{purchased: int, allocated_schools: int, allocated_platform: int, adjustments: int, used: int, refunds: int, unallocated: int, outstanding_balances: int, mismatched_accounts: int}
     */
    public function reconciliation(): array
    {
        $sum = fn (string $accountType, array $types) => (int) DB::connection('central')->table('sms_credit_ledger as l')
            ->join('sms_credit_accounts as a', 'a.id', '=', 'l.account_id')->where('a.account_type', $accountType)->whereIn('l.entry_type', $types)->sum('l.quantity');
        $allocation = [EntryType::PlanAllocation->value, EntryType::TopupAllocation->value];
        $purchased = (int) DB::connection('central')->table('sms_capacity_purchases')->sum('quantity');
        $schools = $sum(SmsCreditAccount::SCHOOL, $allocation);
        $platform = $sum(SmsCreditAccount::PLATFORM, $allocation);
        $used = -1 * ($sum(SmsCreditAccount::SCHOOL, ['consumption', 'emergency_use']) + $sum(SmsCreditAccount::PLATFORM, ['consumption', 'emergency_use']));

        return [
            'purchased' => $purchased, 'allocated_schools' => $schools, 'allocated_platform' => $platform,
            'adjustments' => $sum(SmsCreditAccount::SCHOOL, ['adjustment']) + $sum(SmsCreditAccount::PLATFORM, ['adjustment']),
            'used' => $used, 'refunds' => $sum(SmsCreditAccount::SCHOOL, ['refund']) + $sum(SmsCreditAccount::PLATFORM, ['refund']),
            'unallocated' => $purchased - $schools - $platform,
            'outstanding_balances' => (int) DB::connection('central')->table('sms_credit_ledger')->sum('quantity'),
            'mismatched_accounts' => SmsCreditAccount::query()->where('reconcile_status', 'mismatch')->count(),
        ];
    }

    /** @return Collection<int, \stdClass> post-acceptance undelivered SMS waiting for a goodwill review (D-30) */
    public function undeliveredForReview(int $limit = 100): Collection
    {
        return DB::connection('central')->table('sms_provider_messages as p')
            ->leftJoin('tenants as t', 't.id', '=', 'p.tenant_id')->leftJoin('schools as s', 's.code', '=', 't.school_code')
            ->where('p.status', 'undelivered')->whereNull('p.goodwill_reviewed_at')
            ->orderBy('p.reported_at')->limit($limit)->get(['p.id', 'p.segments', 'p.reported_at', 's.code', 's.name']);
    }

    /** @return array{balance: int, available: int} */
    public function platformAccount(): array
    {
        $account = $this->ledger->platformAccount();

        return ['balance' => $this->ledger->balance($account), 'available' => $this->ledger->available($account)];
    }

    /** @param array{county?: string, district?: string, search?: string} $filters */
    private function schools(array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return DB::connection('central')->table('tenants as t')
            ->join('schools as s', 's.code', '=', 't.school_code')
            ->join('districts as d', 'd.id', '=', 's.registration_district_id')
            ->join('counties as c', 'c.id', '=', 'd.county_id')
            ->when(($filters['county'] ?? '') !== '', fn (Builder $q) => $q->where('c.id', $filters['county']))
            ->when(($filters['district'] ?? '') !== '', fn (Builder $q) => $q->where('d.id', $filters['district']))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('s.name', 'like', '%'.addcslashes($search, '%_').'%')->orWhere('s.code', $search)));
    }
}
