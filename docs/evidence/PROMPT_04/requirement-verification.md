# Prompt 04 — requirement verification

- **Prompt:** 04 — Application foundation
- **Date:** 26 November 2026
- **Branch:** `prompt/04-application-foundation`
- **Authority:** architecture v1.4 §6, §9.2, §9.2.1, §10.6.2, §15.10, §17.4, §18.1–§18.5, §24, §27 Phase 0, §29.A.6, §30.3; catalogue `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md`
- **Matrix:** `docs/traceability/TRACEABILITY_MATRIX.md` (rows below updated)

Rows whose `prompt` field includes 04: TEN-01, PLT-04, AUD-01, SEC-01, SEC-08, SEC-09, SEC-10, FIN-03, PUB-05, PUB-08, RPT-13, IR-03.
None is Gated-EV. EV-01 (legal retention) governs the audit retention placeholder only; it gates nothing in Prompt 04.

| ID | Status after Prompt 04 | What Prompt 04 delivered | Remaining, and where |
|---|---|---|---|
| TEN-01 | Partial | Central/tenant migration split, `central` default connection, `tenant` connection with no database, base models + arch test | Tenant databases, resolver, CDB allow-list test (05) |
| PLT-04 | Partial | `config/alt.php` platform-standard values only; test that it holds no price, fee or rate | School configuration module (15), ownership matrix (47) |
| AUD-01 | Partial | Append-only audit (model, builder, triggers), `record()`/`recordRead()`, redaction, tenant table ready | Tenant audit in use (05), DB-privilege split (38/39) |
| SEC-01 | Partial | `SensitiveEncrypted(Array)` casts, separate key, fail-closed, rotation decryption, arch rule | Models using them (06, 16, 26), rotation job and custody (38) |
| SEC-08 | Partial | problem+json without internals, request IDs, no client-supplied IDs | Authenticated tenant-scoped APIs (05–07), hardening (38) |
| SEC-09 | Partial | Friendly pages with reference numbers that are always in the log | Livewire toast (09) |
| SEC-10 | Partial | Log redaction on every channel (models included), no PII in paths or signed URLs | Exception-message scrubbing, retention jobs (38) |
| FIN-03 | Partial | Money/rate primitives, monetary-record columns, never re-converted | School currency config, rate tables, per-school rounding (23) |
| PUB-05 | Done | Publication store skeleton; public pages read only approved records | — |
| PUB-08 | Partial | Arch rule: public controllers use only `PublicationReader` | Class matrix, publication audit, route-level check (33) |
| RPT-13 | Partial | `ReportOutput` (PDF, XLSX, header, audit, mandatory filters, above-school refused) | Report families (37), D-59 suppression (34) |
| IR-03 | Done | Idempotency store for HTTP, jobs and webhooks (central; tenant table ready) | Tenant use from Prompt 05 |

No requirement is reported Done without a passing test. Partial rows name the prompt that completes them.
