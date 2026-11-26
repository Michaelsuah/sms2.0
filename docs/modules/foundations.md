# Foundations (Prompt 04)

Cross-cutting services that every module uses. They are §29.A.6 foundations and can never be deactivated.
Decisions and reasons: ADRs [0004](../adr/0004-module-structure.md), [0005](../adr/0005-audit-idempotency-money.md),
[0006](../adr/0006-files-encryption-logging.md), [0007](../adr/0007-exports-publication-errors.md).

## Writing a module

```
app/Modules/<Module>/{Models,Actions,Http,Livewire,Policies,Jobs,Events,Listeners,Data,Support}
```

- Add the module's provider (extends `App\Support\Modules\ModuleServiceProvider`) to `config('alt.modules')`.
- Models extend `App\Support\Database\CentralModel` (platform data, §9.2/§9.2.1 only) or `TenantModel` (school
  data). Never `Model` directly, never `setConnection()` (enforced by `tests/Arch/ModuleModelsTest.php`).
- Central migrations go in `database/migrations/central/`, school migrations in `database/migrations/tenant/`.
- Shared code goes in `app/Support`, never in another module.

## Services

| Need | Use | Never |
|---|---|---|
| Record who did what | `AuditLogger::record($action, $subject, before:, after:, reason:, domain:)`; views of sensitive data and every export/download: `recordRead()` | Update or delete an audit row; put personal data in `reason` when a field would do |
| Store a file | `FileStore::put($bytes, new StoredFile(module, ext, permissionsKey, retentionClass, ownerType, ownerId))` — stored for the resolved school, or the platform outside a school; `platformFile: true` for a platform file inside a school request | A binary column; `Storage::url()`; a public disk for private files |
| Give a user a file | Authorize first, then `FileStore::temporaryUrl($file, $user)` (5 minutes, bound to user and school) | A permanent link; personal data in a URL |
| Make a write safe to retry | Route middleware `idempotent` (API), `RunOnce` job middleware, `IdempotencyStore::once()` (webhooks) | Hand-rolled "already done?" checks |
| Handle money | `Money::of('1250.50', 'LRD')`, `ExchangeRate`, `MonetaryAmounts::record()`, `$table->monetaryRecord()`, `HasMonetaryRecord` | Floats, `round()`, editing a stored amount or a used rate |
| Export a report | `ReportOutput::export($table, new ReportContext(user, scope, completeness, ReportLevel::School, $tenantKey), ReportFormat::Pdf, $user, $permissionsKey)` — the level is required | dompdf/OpenSpout/CSV directly (arch test) |
| Show public content | `PublicationReader` in a controller under `Http/Controllers/Public` | Models, `DB::` or any other service there (arch test) |
| Store an MFA secret, identity document number or payment details | Cast `SensitiveEncrypted` / `SensitiveEncryptedArray`, `TEXT` column | `encrypted` (APP_KEY) or plain columns (arch test) |
| Report an error to the user | Throw; the handler shows a friendly page / problem+json with a reference | Showing exception messages to users |
| Log | `Log::info('message', ['key' => $value])`, personal data only as context (redacted, models included) | Personal data in the message text or in exception messages |

## Configuration (`config/alt.php`)

Platform-standard values only: currencies and default precision, rounding, signed-URL lifetime, idempotency
lifetime, audit retention gate (EV-01), redaction keys, sensitive-column patterns, export filters, the D-59
threshold placeholder and SMS segment sizes. **No prices, fees, rates or provider terms** — those are database
configuration entered by AfroLandTech (Prompts 18, 26).

Local setup: `make init` adds `ALT_FIELD_ENCRYPTION_KEY` to the local environment file if it is missing.

## Not yet in place (by design)

| Gap | Where it is closed |
|---|---|
| The current school is never resolved (`NoResolvedTenant`), so school audit events, school files and school idempotency keys refuse to work | Prompt 05 (resolver, tenant migrations, isolation tests) |
| File downloads do not check the permissions key | Prompt 07 |
| Exports above school level are refused | Prompt 34 (D-59 suppression filter) |
| Publication approval workflow and the Table 83 class matrix | Prompt 33 |
| DB-privilege split (runtime user without TRUNCATE/DROP on audit tables); key rotation job and custody | Prompts 38/39 |
| Livewire error toast (today the friendly page shows in Livewire's dialog) | Prompt 09 |
| Exception messages (for example SQL bindings in a `QueryException`) are not redacted in logs | Prompt 38 |
| Rounding mode per school and per currency (the global mode is the fallback) | Prompt 23 |
| Route-level check that public routes use only `PublicationReader` | Prompt 33 |
