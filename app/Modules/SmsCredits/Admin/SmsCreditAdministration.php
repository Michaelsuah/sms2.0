<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Admin;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\LedgerActor;
use App\Modules\SmsCredits\Ledger\LedgerRefused;
use App\Modules\SmsCredits\Models\CapacityPurchase;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\PlatformTerm;
use App\Modules\SmsCredits\Models\ProviderMessage;
use App\Modules\SmsCredits\Models\SmsAlert;
use App\Modules\SmsCredits\Models\SmsCreditAccount;
use App\Modules\SmsCredits\Support\SmsSettings;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The AfroLandTech SMS credits console actions (§12.5 platform view, §22 "allocations platform-only"; SMS-01, SMS-04,
 * SMS-05; D-29–D-32). Every action is authorized here (a platform account holding the permission, the platform.sms
 * feature writable) and audited. Allocations record the agreed amount and reference by hand: no price is ever computed
 * (D-32, EV-11). Corrections are reasoned adjustments only; nothing in the ledger is edited or deleted.
 */
final class SmsCreditAdministration
{
    public const PLATFORM = 'platform';

    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly SmsSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function canView(?Identity $user): bool
    {
        return $this->isPlatformUser($user) && $this->features->allows('platform.sms', 'view') && $this->permissions->has($user, 'sms.view');
    }

    public function canAllocate(?Identity $user): bool
    {
        return $this->canView($user) && $this->features->allows('platform.sms', 'write') && $this->permissions->has($user, 'sms.allocate');
    }

    /**
     * A plan or top-up allocation to a school (tenant id) or to the platform account ("platform", D18-2). The agreed
     * amount is what AfroLandTech and the school agreed, typed by hand; it may be left empty (a plan allocation).
     *
     * @return array{allocation: string, recovered: int}
     */
    public function allocate(?Identity $user, string $target, string $type, int $quantity, string $reference, ?string $agreedAmount, ?string $currency, ?string $note): array
    {
        $user = $this->requireAllocate($user);
        $entryType = match ($type) {
            'plan' => EntryType::PlanAllocation,
            'topup' => EntryType::TopupAllocation,
            default => throw new LedgerRefused('Choose a plan allocation or a top-up.'),
        };
        $reference = trim($reference);
        if (mb_strlen($reference) < 3 || mb_strlen($reference) > 120) {
            throw new LedgerRefused('Give the reference of the agreement, invoice or receipt (3 to 120 characters).');
        }
        [$amount, $currency] = $this->money($agreedAmount, $currency);
        [$account, $tenant] = $this->target($target);
        $result = $this->ledger->allocate($account, $entryType, $quantity, $this->actor($user), [
            'reference' => $reference, 'agreed_amount' => $amount, 'agreed_currency' => $currency, 'reason' => $note === null ? null : mb_substr(trim($note), 0, 255),
        ]);
        $recovered = (int) ($result['recovery']->recovered_quantity ?? 0);
        $this->audit->record('sms.credits_allocated', $result['allocation'], after: ['type' => $entryType->value, 'quantity' => $quantity, 'reference' => $reference,
            'agreed_amount' => $amount, 'agreed_currency' => $currency, 'emergency_recovered' => $recovered, 'account' => $target === self::PLATFORM ? 'platform' : 'school'],
            domain: AuditDomain::Platform, tenant: $tenant !== null ? TenantKey::tryFrom((string) $tenant->key) : null);

        return ['allocation' => (string) $result['allocation']->id, 'recovered' => $recovered];
    }

    /** A reasoned correction (+/−). The only way to correct the ledger (§12.5). */
    public function adjust(?Identity $user, string $target, int $quantity, string $reason): void
    {
        $user = $this->requireAllocate($user);
        [$account, $tenant] = $this->target($target);
        $entry = $this->ledger->adjust($account, $quantity, $this->actor($user), $reason);
        $this->audit->record('sms.credits_adjusted', $entry, after: ['quantity' => $quantity, 'account' => $target === self::PLATFORM ? 'platform' : 'school'],
            reason: trim($reason), domain: AuditDomain::Platform, tenant: $tenant !== null ? TenantKey::tryFrom((string) $tenant->key) : null);
    }

    /** Capacity AfroLandTech bought from the provider, entered by hand for reconciliation (§12.5). Append-only. */
    public function recordCapacityPurchase(?Identity $user, int $quantity, string $provider, string $purchasedOn, string $reference, ?string $agreedAmount, ?string $currency, ?string $note): CapacityPurchase
    {
        $user = $this->requireAllocate($user);
        if ($quantity < 1) {
            throw new LedgerRefused('Enter the number of SMS bought.');
        }
        if (preg_match('/^[a-z][a-z0-9_-]{1,31}$/', $provider) !== 1) {
            throw new LedgerRefused('Name the provider (for example "orange").');
        }
        $date = $this->date($purchasedOn);
        if ($date->isFuture()) {
            throw new LedgerRefused('The purchase date cannot be in the future.');
        }
        $reference = trim($reference);
        if (mb_strlen($reference) < 3 || mb_strlen($reference) > 120) {
            throw new LedgerRefused('Give the provider invoice or order reference (3 to 120 characters).');
        }
        [$amount, $currency] = $this->money($agreedAmount, $currency);
        $purchase = new CapacityPurchase;
        $purchase->forceFill(['quantity' => $quantity, 'provider' => $provider, 'purchased_on' => $date->toDateString(), 'reference' => $reference,
            'agreed_amount' => $amount, 'agreed_currency' => $currency, 'note' => $note === null ? null : mb_substr(trim($note), 0, 1000),
            'recorded_by' => $user->id, 'created_at' => CarbonImmutable::now()])->save();
        $this->audit->record('sms.capacity_recorded', $purchase, after: ['quantity' => $quantity, 'provider' => $provider, 'reference' => $reference], domain: AuditDomain::Platform);

        return $purchase;
    }

    /** D18-1: a platform term for schools with no dated term of their own. Terms never overlap. */
    public function addPlatformTerm(?Identity $user, string $label, string $startsOn, string $endsOn): PlatformTerm
    {
        $user = $this->requireAllocate($user);
        $label = trim($label);
        $start = $this->date($startsOn);
        $end = $this->date($endsOn);
        if ($label === '' || mb_strlen($label) > 60) {
            throw new LedgerRefused('Give the term a name of up to 60 characters.');
        }
        if ($end->lessThanOrEqualTo($start)) {
            throw new LedgerRefused('The term must end after it starts.');
        }

        return DB::connection('central')->transaction(function () use ($user, $label, $start, $end) {
            $overlap = PlatformTerm::query()->lockForUpdate()->where('starts_on', '<=', $end->toDateString())->where('ends_on', '>=', $start->toDateString())->exists();
            if ($overlap) {
                throw new LedgerRefused('This term overlaps another platform term.');
            }
            $term = new PlatformTerm;
            $term->forceFill(['label' => $label, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'created_by' => $user->id])->save();
            $this->audit->record('sms.platform_term_added', $term, after: ['label' => $label, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()], domain: AuditDomain::Platform);

            return $term;
        });
    }

    /** D18-6: the editable defaults. Changing the emergency allowance applies to terms not yet started (D-31). */
    public function updateSetting(?Identity $user, string $key, int $value, string $reason): void
    {
        $user = $this->requireAllocate($user);
        if (! in_array($key, SmsSettings::KEYS, true)) {
            throw new LedgerRefused('Unknown setting.');
        }
        if ($value < ($key === SmsSettings::UNUSUAL_MULTIPLIER ? 1 : 0) || $value > 1_000_000) {
            throw new LedgerRefused('Enter a whole number in range.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new LedgerRefused('Give the reason for the change (at least 5 characters).');
        }
        $before = $this->settings->get($key);
        $this->settings->put($key, $value, $user->id);
        $this->audit->record('sms.setting_changed', null, before: [$key => $before], after: [$key => $value], reason: trim($reason), domain: AuditDomain::Platform);
    }

    public function acknowledgeAlert(?Identity $user, string $alertId): void
    {
        $user = $this->requireView($user);
        $alert = SmsAlert::query()->find($alertId) ?? throw new LedgerRefused('This alert was not found.');
        if ($alert->acknowledged_at === null) {
            $alert->forceFill(['acknowledged_at' => CarbonImmutable::now(), 'acknowledged_by' => $user->id])->save();
            $this->audit->record('sms.alert_acknowledged', $alert, after: ['kind' => $alert->kind], domain: AuditDomain::Platform);
        }
    }

    /**
     * D-30: an SMS the provider accepted but did not deliver stays charged; AfroLandTech reviews it and may give a
     * goodwill adjustment (a reasoned adjustment of the school's account), or none. Either way it leaves the list.
     */
    public function reviewUndelivered(?Identity $user, string $providerMessageId, int $goodwillCredits, string $reason): void
    {
        $user = $this->requireAllocate($user);
        $message = ProviderMessage::query()->whereKey($providerMessageId)->where('status', ProviderMessage::UNDELIVERED)->whereNull('goodwill_reviewed_at')->first()
            ?? throw new LedgerRefused('This message is not waiting for review.');
        if ($goodwillCredits < 0 || $goodwillCredits > (int) $message->segments) {
            throw new LedgerRefused('A goodwill adjustment is between 0 and the credits the message used.');
        }
        if ($goodwillCredits > 0) {
            $this->adjust($user, (string) ($message->tenant_id ?? self::PLATFORM), $goodwillCredits, 'Goodwill for an undelivered SMS (D-30): '.trim($reason));
        }
        $message->forceFill(['goodwill_reviewed_at' => CarbonImmutable::now()])->save();
        $this->audit->record('sms.undelivered_reviewed', $message, after: ['goodwill_credits' => $goodwillCredits], reason: trim($reason), domain: AuditDomain::Platform);
    }

    /** @phpstan-assert-if-true CentralUser $user */
    private function isPlatformUser(?Identity $user): bool
    {
        return $user instanceof CentralUser && $user->authGuard() === AuthGuard::Platform && ! $user->isSuspended();
    }

    private function requireAllocate(?Identity $user): CentralUser
    {
        if (! $user instanceof CentralUser || ! $this->canAllocate($user)) {
            throw new AuthorizationException('You are not permitted to allocate or adjust SMS credits.');
        }

        return $user;
    }

    private function requireView(?Identity $user): CentralUser
    {
        if (! $user instanceof CentralUser || ! $this->canView($user)) {
            throw new AuthorizationException('You are not permitted to view SMS credits.');
        }

        return $user;
    }

    /** @return array{0: SmsCreditAccount, 1: Tenant|null} */
    private function target(string $target): array
    {
        if ($target === self::PLATFORM) {
            return [$this->ledger->platformAccount(), null];
        }
        $tenant = Tenant::query()->find($target) ?? throw new LedgerRefused('This school was not found.');

        return [$this->ledger->schoolAccount($tenant->id), $tenant];
    }

    /** @return array{0: string|null, 1: string|null} decimal string (never a float, ADR 0005) and currency */
    private function money(?string $amount, ?string $currency): array
    {
        $amount = $amount === null ? '' : trim($amount);
        if ($amount === '') {
            return [null, null];
        }
        if (preg_match('/^\d{1,15}(\.\d{1,4})?$/', $amount) !== 1) {
            throw new LedgerRefused('Enter the agreed amount as a number, for example 1500 or 1500.50.');
        }
        if (! array_key_exists((string) $currency, (array) config('alt.money.currencies'))) {
            throw new LedgerRefused('Choose the currency of the agreed amount.');
        }

        return [$amount, (string) $currency];
    }

    private function date(string $value): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new LedgerRefused('Enter a date.');
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $value)?->startOfDay() ?? throw new LedgerRefused('Enter a date.');
    }

    private function actor(CentralUser $user): LedgerActor
    {
        return new LedgerActor('platform', $user->id, mb_substr($user->displayName(), 0, 191));
    }
}
