<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Onboarding\Models\PrincipalContact;
use App\Modules\Onboarding\Models\ProfileChangeRequest;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Onboarding\Models\SchoolProfileHistory;
use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * School profile change requests (§8.5 "A school administrator can view the school's own profile and submit change
 * requests (for example, a new Principal), which AfroLandTech applies", PLT-03, AC5; Prompt 12 task 7).
 *
 *  - A school asks: only a staff member of the RESOLVED school holding profile.request_change. The profile is the
 *    resolved school's own; nothing from the request picks a school (TEN-03).
 *  - AfroLandTech applies or declines (onboarding.manage). A name change also needs registry.manage, because the
 *    official name lives in the school registry (§8.5 "names may be corrected through audited platform actions").
 *  - Every step is audited in the platform log and in the school's own log, and kept in the profile history.
 */
final class ProfileChanges
{
    public const PERMISSION = 'profile.request_change';

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
        private readonly OnboardingAuthority $authority,
        private readonly AuditLogger $audit,
        private readonly TenantDatabaseResolver $resolver,
        private readonly RegistryService $registry,
    ) {}

    /** The resolved school's own central profile, or null before it was provisioned through onboarding. */
    public function ownProfile(): ?SchoolProfile
    {
        $tenantId = $this->context->tenantId();

        return $tenantId === null ? null : SchoolProfile::forTenant($tenantId);
    }

    public function mayRequest(?SchoolUser $user): bool
    {
        return $user !== null && $user->authGuard() === AuthGuard::School && ! $user->isSuspended()
            && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId()
            && $this->permissions->has($user, self::PERMISSION) && $this->features->allows('platform.tenancy', FeatureAction::View->value);
    }

    /** @param array<string, mixed> $proposed */
    public function submit(SchoolUser $actor, string $field, array $proposed, ?string $message): ProfileChangeRequest
    {
        if (! $this->mayRequest($actor)) {
            throw new AuthorizationException('Only a staff member of this school with permission to request profile changes can do this.');
        }
        $profile = $this->ownProfile() ?? throw new OnboardingRefused('Your school has no onboarding profile yet. Contact AfroLandTech.');
        $clean = $this->validateProposal($field, $proposed, $message);
        $message = $this->text($message, 1000);

        $request = new ProfileChangeRequest;
        $request->forceFill(['reference' => ProfileChangeRequest::newReference(), 'school_profile_id' => $profile->id, 'tenant_id' => $profile->tenant_id,
            'field' => $field, 'proposed' => $clean, 'message' => $message, 'status' => ProfileChangeRequest::SUBMITTED,
            'requested_by_ref' => $actor->opaqueRef(), 'requested_at' => CarbonImmutable::now('UTC')])->save();

        $subject = AuditSubject::of('profile_change_request', $request->reference);
        $this->audit->record('profile.change_requested', $subject, after: ['field' => $field], domain: AuditDomain::School, actor: AuditActor::fromUser($actor));
        $tenant = Tenant::query()->findOrFail($profile->tenant_id);
        $this->audit->record('profile.change_requested', $subject, after: ['field' => $field], domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));

        return $request;
    }

    /** @return Collection<int, ProfileChangeRequest> the resolved school's own requests */
    public function ownRequests(): Collection
    {
        $tenantId = $this->context->tenantId();

        return ProfileChangeRequest::query()->where('tenant_id', (string) $tenantId)->orderByDesc('requested_at')->limit(50)->get();
    }

    public function apply(CentralUser $actor, ProfileChangeRequest $request, string $reason): void
    {
        $this->authority->require($actor, OnboardingAuthority::MANAGE);
        $reason = $this->reason($reason);

        $tenant = DB::connection('central')->transaction(function () use ($actor, $request, $reason) {
            $fresh = $this->lockSubmitted($request);
            $profile = SchoolProfile::query()->whereKey($fresh->school_profile_id)->lockForUpdate()->firstOrFail();
            [$before, $after] = $this->applyChange($actor, $profile, $fresh, $reason);

            (new SchoolProfileHistory)->forceFill(['school_profile_id' => $profile->id, 'field' => $fresh->field, 'before' => $before, 'after' => $after,
                'reason' => $reason, 'change_request_id' => $fresh->id, 'changed_by' => $actor->id, 'changed_at' => CarbonImmutable::now('UTC')])->save();
            $fresh->forceFill(['status' => ProfileChangeRequest::APPLIED, 'decided_by' => $actor->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
            $request->setRawAttributes($fresh->getAttributes(), true);
            $tenant = Tenant::query()->findOrFail($fresh->tenant_id);
            $this->audit->record('profile.change_applied', AuditSubject::of('profile_change_request', $fresh->reference), after: ['field' => $fresh->field],
                reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));

            return $tenant;
        });

        $this->tellSchool($tenant, 'profile.change_applied', $request, $reason, $actor);
    }

    public function decline(CentralUser $actor, ProfileChangeRequest $request, string $reason): void
    {
        $this->authority->require($actor, OnboardingAuthority::MANAGE);
        $reason = $this->reason($reason);

        $tenant = DB::connection('central')->transaction(function () use ($actor, $request, $reason) {
            $fresh = $this->lockSubmitted($request);
            $fresh->forceFill(['status' => ProfileChangeRequest::DECLINED, 'decided_by' => $actor->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
            $request->setRawAttributes($fresh->getAttributes(), true);
            $tenant = Tenant::query()->findOrFail($fresh->tenant_id);
            $this->audit->record('profile.change_declined', AuditSubject::of('profile_change_request', $fresh->reference), after: ['field' => $fresh->field],
                reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));

            return $tenant;
        });

        $this->tellSchool($tenant, 'profile.change_declined', $request, $reason, $actor);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function applyChange(CentralUser $actor, SchoolProfile $profile, ProfileChangeRequest $request, string $reason): array
    {
        $p = $request->proposed;

        switch ($request->field) {
            case 'principal':
                $today = CarbonImmutable::now('UTC')->startOfDay();
                $current = $profile->principals()->whereNull('effective_to')->lockForUpdate()->first();
                if ($current !== null) {
                    $current->forceFill(['effective_to' => $current->effective_from->lt($today) ? $today->subDay() : $today])->save();
                }
                (new PrincipalContact)->forceFill(['school_profile_id' => $profile->id, 'name' => $p['name'], 'phone' => $p['phone'] ?? null, 'email' => $p['email'] ?? null,
                    'effective_from' => $today, 'reason' => $reason, 'recorded_by' => $actor->id, 'created_at' => CarbonImmutable::now('UTC')])->save();

                return [['name' => $current?->name], ['name' => $p['name']]];

            case 'school_name':
                $school = $profile->school()->firstOrFail();
                $before = $school->name;
                try {
                    $this->registry->rename(RegistryActor::user($actor), $school, (string) $p['name'], $reason);
                } catch (RegistryRefused $e) {
                    throw new OnboardingRefused($e->getMessage());
                } catch (AuthorizationException) {
                    throw new OnboardingRefused('A name change also needs the registry permission (registry.manage). Ask a registry administrator to apply it.');
                }

                return [['name' => $before], ['name' => $p['name']]];

            case 'address':
                $before = ['address' => $profile->address];
                $profile->forceFill(['address' => $p['address']])->save();

                return [$before, ['address' => $p['address']]];

            case 'category':
                $before = ['category' => $profile->category->name];
                $profile->forceFill(['category_id' => $p['category_id']])->save();

                return [$before, ['category' => SchoolCategory::query()->findOrFail($p['category_id'])->name]];

            case 'levels':
                $before = ['levels' => $profile->levels()->pluck('name')->all()];
                $profile->levels()->sync($p['level_ids']);

                return [$before, ['levels' => SchoolLevel::query()->whereIn('id', $p['level_ids'])->ordered()->pluck('name')->all()]];

            case 'estimated_enrolment':
                $before = ['estimated_enrolment' => $profile->estimated_enrolment];
                $profile->forceFill(['estimated_enrolment' => (int) $p['estimated_enrolment']])->save();

                return [$before, ['estimated_enrolment' => (int) $p['estimated_enrolment']]];

            default:
                // "Something else": nothing is changed automatically; the reason says what AfroLandTech did.
                return [[], ['note' => 'Handled by AfroLandTech']];
        }
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @return array<string, mixed>
     */
    private function validateProposal(string $field, array $proposed, ?string $message): array
    {
        $rules = match ($field) {
            'principal' => ['name' => ['required', 'string', 'max:160'], 'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()-]{6,32}$/', 'required_without:email'], 'email' => ['nullable', 'email:rfc', 'max:191']],
            'school_name' => ['name' => ['required', 'string', 'max:160']],
            'address' => ['address' => ['required', 'string', 'max:255']],
            'category' => ['category_id' => ['required', 'string', Rule::exists('central.school_categories', 'id')->where('is_active', true)]],
            'levels' => ['level_ids' => ['required', 'array', 'min:1'], 'level_ids.*' => ['string', 'distinct', Rule::exists('central.school_levels', 'id')->where('is_active', true)]],
            'estimated_enrolment' => ['estimated_enrolment' => ['required', 'integer', 'min:1', 'max:100000']],
            'other' => [],
            default => throw new OnboardingRefused('Choose what you want to change.'),
        };
        if ($field === 'other' && trim((string) $message) === '') {
            throw new OnboardingRefused('Describe the change you need.');
        }

        $proposed = array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_intersect_key($proposed, $rules));
        $proposed = array_filter($proposed, fn ($v) => $v !== '' && $v !== null);

        return Validator::make($proposed, $rules, ['phone.required_without' => 'Give the new Principal\'s phone number or email address.'],
            ['name' => 'name', 'phone' => 'phone', 'email' => 'email', 'address' => 'address', 'category_id' => 'category', 'level_ids' => 'levels', 'estimated_enrolment' => 'estimated enrolment'])->validate();
    }

    private function lockSubmitted(ProfileChangeRequest $request): ProfileChangeRequest
    {
        $fresh = ProfileChangeRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
        if ($fresh->status !== ProfileChangeRequest::SUBMITTED) {
            throw new OnboardingRefused('This request was already decided.');
        }

        return $fresh;
    }

    /** The school sees the outcome in its own audit log (the platform resolves exactly that one school). */
    private function tellSchool(Tenant $tenant, string $action, ProfileChangeRequest $request, string $reason, CentralUser $actor): void
    {
        try {
            $this->resolver->run($tenant, ResolutionPurpose::Job, fn () => $this->audit->record($action, AuditSubject::of('profile_change_request', $request->reference),
                after: ['field' => $request->field], reason: $reason, domain: AuditDomain::School, actor: AuditActor::fromUser($actor)));
        } catch (\Throwable $e) {
            // The platform entry exists; a school that cannot be opened now (e.g. suspended) is noted there.
            report($e);
            $this->audit->record('profile.school_log_unavailable', AuditSubject::of('profile_change_request', $request->reference), tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($actor));
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new OnboardingRefused('Give a reason of 5 to 500 characters. The school sees it.');
        }

        return $reason;
    }

    private function text(?string $text, int $max): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
