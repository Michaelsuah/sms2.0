<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\DeliveryRunner;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Engine\SmsCreditAlertListener;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\Notifications\Stores\NotificationStore;
use App\Modules\Notifications\Stores\PlatformStore;
use App\Modules\Notifications\Stores\SchoolStore;
use App\Modules\SmsCredits\Alerts\SmsAlerts;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\SmsCredits\Models\SmsAlert;
use App\Modules\SmsCredits\Models\SmsCreditAccount;
use App\Modules\SmsCredits\Support\SmsSettings;
use App\Modules\Tenancy\Support\ForEachTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Nightly SMS housekeeping (§12.5, D18-6; SMS-01, SMS-04):
 *  1. every account's cached balance is checked against the sum of its ledger entries (the sum is the truth);
 *  2. SMS deliveries stuck in "queued" or "sending" longer than alt.sms.stale_reservation_hours are failed before
 *     acceptance, which releases their credits (D-30: never charged for what the provider never accepted);
 *  3. unusual consumption (today above the multiplier × the 30-day daily average and above the minimum) raises one
 *     alert per school and day for AfroLandTech;
 *  4. open reservations older than the stale age that are not scheduled are counted and reported, never guessed at.
 */
final class ReconcileSmsCommand extends Command
{
    protected $signature = 'sms:reconcile';

    protected $description = 'Reconcile SMS balances, fail stuck SMS deliveries (releasing credits) and raise unusual-consumption alerts';

    public function handle(CreditLedger $ledger, ForEachTenant $forEach, DeliveryRunner $runner, SchoolStore $school, PlatformStore $platform,
        SmsAlerts $alerts, SmsSettings $settings, NotificationEngine $engine): int
    {
        $mismatches = 0;
        SmsCreditAccount::query()->orderBy('id')->each(function (SmsCreditAccount $account) use ($ledger, &$mismatches) {
            if (! $ledger->reconcile($account)) {
                $mismatches++;
                Log::error('sms.reconcile_mismatch', ['account' => $account->id]);
            }
        });

        $cutoff = CarbonImmutable::now()->subHours(max(1, (int) config('alt.sms.stale_reservation_hours', 24)));
        [$stuck, $released] = $this->sweep($runner, $ledger, $platform, $cutoff);
        $forEach->run('sms.sweep_stuck', function () use ($runner, $ledger, $school, $cutoff, &$stuck, &$released) {
            [$deliveries, $reservations] = $this->sweep($runner, $ledger, $school, $cutoff);
            $stuck += $deliveries;
            $released += $reservations;
        });

        $unusual = 0;
        $multiplier = max(1, $settings->get(SmsSettings::UNUSUAL_MULTIPLIER));
        $minimum = max(0, $settings->get(SmsSettings::UNUSUAL_MINIMUM));
        $now = CarbonImmutable::now();
        SmsCreditAccount::query()->where('account_type', SmsCreditAccount::SCHOOL)->orderBy('id')->each(function (SmsCreditAccount $account) use ($alerts, $engine, $multiplier, $minimum, $now, &$unusual) {
            // The last 24 hours have no upper bound: MySQL rounds fractional seconds when storing, so an entry written in
            // this very second can be stored a moment "after" $now.
            $used = fn (CarbonImmutable $from, ?CarbonImmutable $to) => -1 * (int) LedgerEntry::query()->where('account_id', $account->id)
                ->whereIn('entry_type', [EntryType::Consumption->value, EntryType::EmergencyUse->value])->where('occurred_at', '>=', $from)
                ->when($to !== null, fn ($q) => $q->where('occurred_at', '<', $to))->sum('quantity');
            $today = $used($now->subDay(), null);
            $average = intdiv($used($now->subDays(31), $now->subDay()), 30);
            if ($today > $minimum && $today > $multiplier * $average) {
                $alert = $alerts->raise(SmsAlert::UNUSUAL, $account->tenant_id, 'unusual:'.$account->tenant_id.':'.$now->toDateString(), ['used_24h' => $today, 'daily_average' => $average]);
                if ($alert !== null) {
                    $unusual++;
                    $engine->raise(new NotificationRequest(NotificationTypes::SMS_PLATFORM_ALERT, [RecipientSpec::group('holders', ['permissions' => SmsCreditAlertListener::PLATFORM_RECIPIENTS])], 'sms',
                        ['title' => 'Unusual SMS use by a school', 'message' => "A school used {$today} SMS credits in the last 24 hours; its daily average over the previous 30 days is {$average}. See the SMS credits console."],
                        idempotencyKey: 'unusual:'.$alert->id));
                }
            }
        });

        $stale = Reservation::query()->where('status', Reservation::OPEN)->whereNull('scheduled_for')->where('created_at', '<', $cutoff)->count();
        if ($stale > 0) {
            Log::warning('sms.stale_reservations', ['count' => $stale]);
        }

        $this->info("Balance mismatches corrected: {$mismatches}");
        $this->info("Stuck SMS deliveries failed (credits released): {$stuck}");
        $this->info("Unusual-consumption alerts: {$unusual}");
        $this->info("Stale reservations released: {$released}");
        $this->info("Open reservations older than the stale age: {$stale}");

        return self::SUCCESS;
    }

    /**
     * 1. Deliveries stuck in queued or sending: completed as sent if the provider accepted them, otherwise failed with
     *    their credits released (DeliveryRunner::giveUp).
     * 2. Reservations still open after the stale age whose message no longer has anything waiting or being sent (a
     *    worker that died before the message was recorded, or between charging and settling): what they still hold is
     *    released, so it never blocks the school's balance (ADR 0023 §4).
     *
     * @return array{0: int, 1: int} deliveries given up, reservations released
     */
    private function sweep(DeliveryRunner $runner, CreditLedger $ledger, NotificationStore $store, CarbonImmutable $cutoff): array
    {
        $ids = ($store->deliveries())::query()->whereIn('status', ['queued', 'sending'])->where('updated_at', '<', $cutoff)->limit(1000)->pluck('id');
        foreach ($ids as $id) {
            $runner->giveUp($store, (string) $id, 'stale');
        }

        $tenantId = $store->key() === 'school' ? $store->tenantId() : null;
        $released = 0;
        $open = Reservation::query()->where('status', Reservation::OPEN)->where('created_at', '<', $cutoff)
            ->where(fn ($q) => $q->whereNull('scheduled_for')->orWhere('scheduled_for', '<', $cutoff))
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId), fn ($q) => $q->whereNull('tenant_id'))
            ->orderBy('created_at')->limit(1000)->get();
        foreach ($open as $reservation) {
            $busy = ($store->deliveries())::query()->where('sms_message_id', $reservation->message_ref)->whereIn('status', ['queued', 'sending', 'scheduled'])->exists();
            if (! $busy) {
                $ledger->releaseAll($reservation->id);
                Log::warning('sms.stale_reservation_released', ['reservation' => $reservation->id]);
                $released++;
            }
        }

        return [$ids->count(), $released];
    }
}
