<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Http\Middleware;

use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureUnavailable;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware feature:<key>,<mode> (Prompt 08 task 6, §8.7.3, FEA-03). mode = read | write (default write).
 * Runs after the identity chain, so the school is already resolved. Read-only allows read; Inactive answers 404 with
 * the friendly page. It is persistent Livewire middleware, so /livewire/update re-checks it. Policies still check
 * feature state, permission and scope for each record: this is the coarse gate.
 */
final class RequireFeature
{
    public function __construct(private readonly RuntimeFeatureGate $gate, private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $featureKey, string $mode = 'write'): Response
    {
        if ($mode !== 'read' && $mode !== 'write') {
            throw new \InvalidArgumentException("feature middleware mode must be read or write, got [{$mode}].");
        }

        $action = FeatureAction::fromName($mode);
        if (! $this->gate->permits($featureKey, $action)) {
            throw FeatureUnavailable::for($this->stateForMessage($featureKey));
        }

        return $next($request);
    }

    private function stateForMessage(string $featureKey): FeatureState
    {
        $tenantId = $this->context->tenantId();
        $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);

        return $tenant === null ? FeatureState::Inactive : $this->gate->stateFor($tenant, $featureKey);
    }
}
