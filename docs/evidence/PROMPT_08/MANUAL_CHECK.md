# Prompt 08 §13 — manual verification (for a person)

"In the platform UI, deactivate a dummy capability for demo1. Check the impact preview and the history. Confirm demo2 is unaffected."

Status: **not yet performed by a person.** Claude Code did not create accounts in the development database. The same flow is automated in `tests/Acceptance/Prompt08/Ac3DeactivationPreservesDataTest.php` and `tests/Isolation/FeatureStateIsolationTest.php`.

## Steps (development stack, `make up`)

1. `make migrate`, `make artisan cmd="features:sync"`, `make artisan cmd="authorization:sync --tenants"`.
2. Create a platform account (`php artisan identity:create-user`, Prompt 06) and give it a role holding `features.activate` and `plans.manage` (granted individually).
3. Sign in at `/platform/login` (two-step login), open **Catalog**, set a capability such as **Emergency SMS** (`sms.emergency`) and what it needs to **Pilot**, with a reason. (Or pick a simple module such as `inventory`.)
4. **Schools → demo1**: record a **Grant** override for it, then **Activate** it. Do the same for demo2.
5. demo1: **Deactivate** → Inactive → **Preview the impact**: check the features that stop with it, users affected, dependents, pending items (none until modules provide them). Give a reason, **Confirm**.
6. Check demo1's state is Inactive and the **History** shows the change with its impact and the notice row.
7. **Schools → demo2**: the feature is still **Active**; its history has no deactivation.
8. Record the result (date, name, screenshots) here and in the register.
