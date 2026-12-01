# Authorization module — developer guide

`app/Modules/Authorization` (Prompt 07, ADR 0010). Read this before you add a route, a Livewire component, a policy or a governance query. Rule: **role permission + assignment or geographic scope + feature state, on the server, on every request** (§8.7.3, §16). Hiding a menu is never the control.

## Adding a permission
1. Add it to `Catalog/PermissionCatalog.php` in the right domain. Use the key `module.action`, the feature key, and a description with its §. Flags: `M` if it belongs to a D-61 category (school administration, finance, payroll, HR); `S` if §16.2 or the module section says it is never implied by an administrator role.
2. Bump `PermissionCatalog::VERSION`. Never rename or reuse a key; remove a key only by deleting it (it is retired).
3. Add it to a template in `Catalog/RoleTemplates.php` only if the document names a default holder. Otherwise nobody holds it until a school grants it.
4. Run `php artisan authorization:catalog-doc` and commit `docs/security/permission-catalog.md`.
5. Deploy: `php artisan authorization:sync --tenants`.

## Protecting a route
- Put it inside its domain's route group. The group already applies `authz.domain:<domain>` and the identity chain (`auth`, `tenant`, `identity.session`, `identity.device`, `identity.mfa`).
- Add `authz.permission:<guard>,<key>` for the coarse gate. Add `identity.recent:<guard>` for approvals, exports and role grants (Q-078).
- **Add the route to `tests/Authorization/matrix.php`**, with the expected status per bucket and role. The matrix test fails on a missing route.

## Writing a policy
```php
final class GradeSheetPolicy extends ModulePolicy
{
    public function compile(Identity $user, ClassSection $class, ReportType $type): bool
    {
        return $this->allows($user, $type->permission('compile'),
            ScopeTarget::gradeSheet($class->academicYearRef(), $class->ref(), $type, 'compile'), 'view');
    }
}
```
`allows()` = feature state AND permission AND scope. Since Prompt 08 the feature state is the real one (`RuntimeFeatureGate`, ADR 0011, docs/modules/feature-management.md). In tests, make the modules you need usable with `Tests\Fixtures\FeatureManagement\Features::enable($school, 'results')`. `authz.permission` also checks the permission's feature state (P07-F4).

## Livewire
`use AuthorizesComponent;` and implement `authorizeComponent()`. It runs on mount and before every later request. Mark IDs `#[Locked]`. Still call the policy with the record in each action.

## Governance queries
Extend `Geo\GeoScopedRepository` and send every query through `$this->scoped($query)`. That applies `->withinGeoScope($scope, ['school' => …, 'district' => …, 'county' => …])`. With no active assignment it returns no rows. Exports use `$scope->exportContext(...)` with `ReportOutput`. `tests/Arch/GovernanceGeoScopeTest.php` fails for a repository that skips the scope.

## Grants and assignments
Only `Access\RoleManager` (roles, grants) and `Scope\AssignmentService` (class-subject, sponsor, assistant grants) change them. Both authorize, need a reason and audit. Never attach roles or permissions directly in application code.

## Maker-checker (D-60)
```php
$request = $approvals->open($user, ApprovalOperation::SchoolPayment, 'payment', $id, $payload, $reason, $amount, $threshold);
// another person:
$approvals->approve($approver, $request, $payload, $reason);
// when executing, inside the same transaction as the operation:
$approvals->consume($executor, $request, $payload);
```
Use `ApprovalService::requiresApproval($amount, $threshold)`: with no configured threshold, two people are always needed. Each owning prompt adds the security plan §5.4 tests and updates the wiring table in the execution register.

## Support access
Gate `platform.support-access` = the `support.access` platform permission (`PlatformContext`, Prompt 05). Module code that serves a support read must call `SupportAccessPolicy::mayRead($featureKey, $permission)`. Support never writes.
