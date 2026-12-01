<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Requests;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Activation\PlatformAuthority;
use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\ChangeRequestStatus;
use App\Modules\FeatureManagement\Models\FeatureChangeRequest;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * School requests for feature changes (§8.4.1 "sees its active modules and requests changes", §29.C "Feature
 * activation: PR I, SA I", FEA-02). The school can only ASK: it never changes a state (§22). The request belongs to the
 * requester's own resolved school; there is no school identifier in the input (§18.4). A platform administrator with
 * features.activate approves or declines; an approval is then carried out through ActivationService with its usual
 * checks.
 */
final class ChangeRequestService
{
    public const PERMISSION = 'features.request';

    public function __construct(
        private readonly Permissions $permissions,
        private readonly PlatformAuthority $authority,
        private readonly CatalogRepository $catalog,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function submit(SchoolUser $user, string $featureKey, string $change, string $reason): FeatureChangeRequest
    {
        if (! $this->permissions->has($user, self::PERMISSION)) {
            throw new AuthorizationException('You do not have permission to request feature changes.');
        }

        $tenantId = $this->context->requireTenantId();
        if ($user->schoolTenantId() !== $tenantId) {
            throw new AuthorizationException('You can only request changes for your own school.');
        }
        if ($change !== 'activate' && $change !== 'deactivate') {
            throw new FeatureChangeRefused('Choose activate or deactivate.');
        }
        $feature = $this->catalog->find($featureKey);
        if ($feature === null || $feature->activation_class !== ActivationClass::Central) {
            throw new FeatureChangeRefused('Requests are for centrally activated modules only.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new FeatureChangeRefused('Tell AfroLandTech why (at least 5 characters).');
        }
        if (FeatureChangeRequest::query()->where('tenant_id', $tenantId)->where('feature_key', $featureKey)->where('status', ChangeRequestStatus::Open->value)->exists()) {
            throw new FeatureChangeRefused('Your school already has an open request for this module.');
        }

        $request = FeatureChangeRequest::query()->create([
            'tenant_id' => $tenantId,
            'feature_key' => $featureKey,
            'requested_change' => $change,
            'reason' => mb_substr($reason, 0, 1000),
            'requested_by' => $user->identityId(),
            'status' => ChangeRequestStatus::Open,
        ]);

        // In the school's own log (who asked) and the platform log (school key only).
        $this->audit->record('features.change_requested', $request, after: ['feature' => $featureKey, 'change' => $change], reason: $reason,
            domain: AuditDomain::School, actor: AuditActor::fromUser($user));
        $this->audit->record('features.change_requested', $request, after: ['feature' => $featureKey, 'change' => $change], reason: $reason,
            domain: AuditDomain::Platform, tenant: $this->context->key(), actor: AuditActor::system('School request'));

        return $request;
    }

    public function withdraw(SchoolUser $user, FeatureChangeRequest $request): void
    {
        if ($request->tenant_id !== $this->context->requireTenantId() || $request->requested_by !== $user->identityId()) {
            throw new AuthorizationException('You can only withdraw your own requests.');
        }
        $this->close($request, ChangeRequestStatus::Withdrawn, null, null);
        $this->audit->record('features.change_request_withdrawn', $request, domain: AuditDomain::School, actor: AuditActor::fromUser($user));
    }

    public function decide(CentralUser $actor, FeatureChangeRequest $request, bool $approve, string $note): void
    {
        $this->authority->require($actor);
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new FeatureChangeRefused('Give the school a short explanation (at least 5 characters).');
        }

        $this->close($request, $approve ? ChangeRequestStatus::Approved : ChangeRequestStatus::Declined, $actor->id, $note);
        $tenant = Tenant::query()->find($request->tenant_id);
        $this->audit->record('features.change_request_'.($approve ? 'approved' : 'declined'), $request, after: ['feature' => $request->feature_key],
            reason: $note, tenant: $tenant === null ? null : new TenantKey($tenant->key), actor: AuditActor::fromUser($actor));
    }

    private function close(FeatureChangeRequest $request, ChangeRequestStatus $status, ?string $by, ?string $note): void
    {
        $updated = FeatureChangeRequest::query()->whereKey($request->id)->where('status', ChangeRequestStatus::Open->value)->update([
            'status' => $status->value,
            'decided_by' => $by,
            'decision_note' => $note,
            'decided_at' => CarbonImmutable::now(),
        ]);

        if ($updated !== 1) {
            throw new FeatureChangeRefused('This request is no longer open.');
        }

        $request->refresh();
    }
}
