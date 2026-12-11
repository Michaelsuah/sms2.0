<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\Platform;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\SmsCredits\Admin\SmsCreditAdministration;
use App\Modules\SmsCredits\Admin\SmsCreditReports;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\LedgerRefused;
use App\Modules\SmsCredits\Models\CapacityPurchase;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\PlatformTerm;
use App\Modules\SmsCredits\Models\SmsAlert;
use App\Modules\SmsCredits\Support\SmsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The AfroLandTech SMS credits console (§12.5 platform view; SMS-01, SMS-04, SMS-05; D-29–D-32, D18-2, D18-4, D18-6).
 * Viewing needs sms.view or sms.allocate; every change needs sms.allocate and is authorized and audited again in
 * SmsCreditAdministration. Amounts are typed by hand; nothing is priced (D-32).
 */
#[Layout('platform-admin::layout')]
#[Title('SMS credits')]
final class SmsCreditsConsole extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;
    use WithPagination;

    public const TABS = ['balances' => 'Schools', 'usage' => 'Usage', 'alerts' => 'Alerts', 'undelivered' => 'Undelivered review', 'capacity' => 'Capacity and reconciliation', 'platform' => 'Platform account', 'settings' => 'Settings and terms'];

    public string $tab = 'balances';

    public string $county = '';

    public string $district = '';

    public string $search = '';

    public bool $pendingOnly = false;

    public string $by = 'module';

    public string $from = '';

    public string $to = '';

    // Allocation and adjustment form (a school id, or "platform").
    #[Locked]
    public string $target = '';

    #[Locked]
    public string $targetName = '';

    public string $kind = 'topup';

    public string $quantity = '';

    public string $reference = '';

    public string $amount = '';

    public string $currency = '';

    public string $note = '';

    public string $adjustment = '';

    public string $reason = '';

    // Capacity purchase.
    public string $capQuantity = '';

    public string $capProvider = 'orange';

    public string $capDate = '';

    public string $capReference = '';

    public string $capAmount = '';

    public string $capCurrency = '';

    // Settings and terms.
    /** @var array<string, string> */
    public array $settings = [];

    public string $settingReason = '';

    public string $termLabel = '';

    public string $termStart = '';

    public string $termEnd = '';

    public string $goodwill = '0';

    public ?string $notice = null;

    /** The school (tenant id) or "platform" chosen for the allocation form; read once by updatedPicked(), then cleared. */
    public string $picked = '';

    public function mount(): void
    {
        $this->from = CarbonImmutable::now('Africa/Monrovia')->subDays(30)->toDateString();
        $this->to = CarbonImmutable::now('Africa/Monrovia')->toDateString();
        $this->capDate = CarbonImmutable::now('Africa/Monrovia')->toDateString();
        $this->settings = array_map('strval', app(SmsSettings::class)->all());
    }

    protected function featureKey(): string
    {
        return 'platform.sms';
    }

    protected function authorizeComponent(): bool
    {
        return app(SmsCreditAdministration::class)->canView(auth('platform')->user());
    }

    // Changing tab or choosing a school only reads: they are property updates (hooks), not actions, so Read-only
    // still allows them; every action that writes goes through attempt().
    public function updatedTab(): void
    {
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'balances';
        }
        $this->resetPage();
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['county', 'district', 'search', 'pendingOnly'], true)) {
            $this->resetPage();
        }
    }

    public function updatedPicked(): void
    {
        $tenantId = $this->picked;
        $this->picked = '';
        $this->resetErrorBag();
        if ($tenantId === SmsCreditAdministration::PLATFORM) {
            [$this->target, $this->targetName] = [SmsCreditAdministration::PLATFORM, 'AfroLandTech platform account'];

            return;
        }
        $name = DB::connection('central')->table('tenants as t')->join('schools as s', 's.code', '=', 't.school_code')->where('t.id', $tenantId)->value('s.name');
        if (! is_string($name)) {
            $this->addError('form', 'This school was not found.');

            return;
        }
        [$this->target, $this->targetName] = [$tenantId, $name];
    }

    public function allocate(): void
    {
        if ($this->target === '') {
            $this->addError('form', 'Choose a school (or the platform account) first.');

            return;
        }
        $this->attempt(function () {
            $result = app(SmsCreditAdministration::class)->allocate($this->me(), $this->target, $this->kind, $this->int($this->quantity, 'quantity'), $this->reference,
                $this->amount, $this->currency === '' ? null : $this->currency, $this->note === '' ? null : $this->note);
            $this->reset('quantity', 'reference', 'amount', 'currency', 'note');

            return 'Credits allocated to '.$this->targetName.'.'.($result['recovered'] > 0 ? " {$result['recovered']} emergency credits were taken back (D-31)." : '');
        });
    }

    public function adjust(): void
    {
        if ($this->target === '') {
            $this->addError('form', 'Choose a school (or the platform account) first.');

            return;
        }
        $this->attempt(function () {
            app(SmsCreditAdministration::class)->adjust($this->me(), $this->target, $this->int($this->adjustment, 'adjustment', true), $this->reason);
            $this->reset('adjustment', 'reason');

            return 'The correction was recorded for '.$this->targetName.'.';
        });
    }

    public function recordCapacity(): void
    {
        $this->attempt(function () {
            app(SmsCreditAdministration::class)->recordCapacityPurchase($this->me(), $this->int($this->capQuantity, 'capQuantity'), trim($this->capProvider), $this->capDate,
                $this->capReference, $this->capAmount, $this->capCurrency === '' ? null : $this->capCurrency, null);
            $this->reset('capQuantity', 'capReference', 'capAmount', 'capCurrency');

            return 'The capacity purchase was recorded.';
        });
    }

    public function saveSetting(string $key): void
    {
        $this->attempt(function () use ($key) {
            app(SmsCreditAdministration::class)->updateSetting($this->me(), $key, $this->int($this->settings[$key] ?? '', 'settings.'.$key), $this->settingReason);
            $this->settingReason = '';

            return 'The setting was saved.';
        });
    }

    public function addTerm(): void
    {
        $this->attempt(function () {
            app(SmsCreditAdministration::class)->addPlatformTerm($this->me(), $this->termLabel, $this->termStart, $this->termEnd);
            $this->reset('termLabel', 'termStart', 'termEnd');

            return 'The platform term was added.';
        });
    }

    public function acknowledge(string $alertId): void
    {
        $this->attempt(function () use ($alertId) {
            app(SmsCreditAdministration::class)->acknowledgeAlert($this->me(), $alertId);

            return 'Alert marked as seen.';
        }, write: false);
    }

    public function review(string $providerMessageId): void
    {
        $this->attempt(function () use ($providerMessageId) {
            app(SmsCreditAdministration::class)->reviewUndelivered($this->me(), $providerMessageId, $this->int($this->goodwill, 'goodwill'), $this->reason);
            $this->reset('goodwill', 'reason');

            return 'Reviewed.';
        });
    }

    public function render(): View
    {
        $admin = app(SmsCreditAdministration::class);
        $reports = app(SmsCreditReports::class);
        $tz = 'Africa/Monrovia';
        $filters = ['county' => $this->county, 'district' => $this->district, 'search' => $this->search, 'pending' => $this->pendingOnly];
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) === 1 ? CarbonImmutable::createFromFormat('Y-m-d', $this->from, $tz) : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) === 1 ? CarbonImmutable::createFromFormat('Y-m-d', $this->to, $tz) : null;

        return view('notifications::platform.console', [
            'tabs' => self::TABS,
            'canAllocate' => $admin->canAllocate(auth('platform')->user()),
            'counties' => County::query()->orderBy('name')->pluck('name', 'id')->all(),
            'districts' => $this->county === '' ? [] : District::query()->where('county_id', $this->county)->orderBy('name')->pluck('name', 'id')->all(),
            'balances' => $this->tab === 'balances' ? $reports->balances($filters) : null,
            'usage' => $this->tab === 'usage' ? $reports->usage(in_array($this->by, ['module', 'county', 'district', 'date'], true) ? $this->by : 'module',
                ($from ?? CarbonImmutable::now($tz)->subDays(30))->startOfDay()->utc(), ($to ?? CarbonImmutable::now($tz))->endOfDay()->utc(), $filters) : [],
            'alerts' => $this->tab === 'alerts' ? SmsAlert::query()->orderByRaw('acknowledged_at IS NULL DESC')->orderByDesc('raised_at')->limit(100)->get() : collect(),
            'undelivered' => $this->tab === 'undelivered' ? $reports->undeliveredForReview() : collect(),
            'reconciliation' => $this->tab === 'capacity' ? $reports->reconciliation() : null,
            'purchases' => $this->tab === 'capacity' ? CapacityPurchase::query()->orderByDesc('purchased_on')->limit(50)->get() : collect(),
            'platform' => $this->tab === 'platform' ? $reports->platformAccount() : null,
            'platformEntries' => $this->tab === 'platform' ? LedgerEntry::query()->where('account_id', app(CreditLedger::class)->platformAccount()->id)->orderByDesc('occurred_at')->limit(50)->get() : collect(),
            'terms' => $this->tab === 'settings' ? PlatformTerm::query()->orderByDesc('starts_on')->limit(30)->get() : collect(),
            'currencies' => array_map(fn (array $c) => $c['name'], (array) config('alt.money.currencies')),
            'settingLabels' => [SmsSettings::EMERGENCY_ALLOWANCE => 'Emergency allowance per school per term (credits, D-31)',
                SmsSettings::UNUSUAL_MULTIPLIER => 'Unusual use: times the 30-day daily average', SmsSettings::UNUSUAL_MINIMUM => 'Unusual use: only above this many credits a day'],
        ]);
    }

    private function me(): CentralUser
    {
        $user = auth('platform')->user();
        abort_unless($user instanceof CentralUser, 403);

        return $user;
    }

    private function int(string $value, string $field, bool $signed = false): int
    {
        $value = trim($value);
        if (preg_match($signed ? '/^-?\d{1,9}$/' : '/^\d{1,9}$/', $value) !== 1) {
            throw new LedgerRefused($signed ? 'Enter a whole number of credits; use a minus sign to take credits back.' : 'Enter a whole number.');
        }

        return (int) $value;
    }

    private function attempt(callable $work, bool $write = true): void
    {
        if ($write) {
            $this->requireWritable();
        }
        $this->resetErrorBag();
        $this->notice = null;
        try {
            $this->notice = $work();
            $this->dispatch('alt-toast', type: 'success', message: (string) $this->notice);
        } catch (AuthorizationException $e) {
            $this->addError('form', $e->getMessage() !== '' ? $e->getMessage() : 'You are not permitted to do this.');
        } catch (LedgerRefused|\InvalidArgumentException $e) {
            $this->addError('form', $e->getMessage());
        }
    }
}
