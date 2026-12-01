# Prompt 08 — requirement verification

Requirements assigned to Prompt 08 in `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md`, checked against code, tests and evidence (`docs/traceability/TRACEABILITY_MATRIX.md` updated).

| ID | § | Status | Code | Tests | Notes |
|---|---|---|---|---|---|
| FEA-01 | 8.7.1, 21, 21.1, 29.A, 29.B | **Done** | `app/Modules/FeatureManagement/Catalog/` | AC1, `FeatureCatalogTest` | 81 entries (65 modules, 11 submodules, 5 capabilities); all §29.A rows; dependencies from §21/§21.1/§29 (P only on P, Q-108) |
| FEA-02 | 8.7.2 | **Done (Prompt 08 part)** | `Activation/`, `Livewire/`, `Requests/` | `ActivationRulesTest`, `ScreensAndRequestsTest`, `ReviewFixesTest` | Usage reports beyond adoption counts → Prompt 37 (P08-F5) |
| FEA-03 | 8.7.3, 16.2, 18.5 | **Done** | `Runtime/`, `Http/Middleware/RequireFeature.php`, `Authorization/Http/Middleware/RequirePermission.php` | AC2, AC5, isolation | Cached per school, invalidated on change |
| FEA-04 | 8.7.4, D-66 | **Done (Prompt 08 part); partial: notice delivery** | `Activation/`, `Preview/`, `Jobs/`, `Notices/` | AC3, AC4, `ReviewFixesTest` | Notices queued and recorded; delivered only through the interim log channel until Prompt 18 (P08-F1). Modules provide pending items from Prompt 18 (P08-F2) |
| FEA-05 | 8.7.4, 29.B, D-49 | **Done** | `Runtime/FeatureStateResolver.php`, `Activation/` | AC1, `ActivationRulesTest` | Released base entries cannot be taken back (Q-110) |
| FEA-06 | 8.7.4, 29.A.6, 29.B | **Done** | `Catalog/Foundations.php` | AC1, `FeatureCatalogTest` | |

Related follow-ups closed: P07-F4 (feature-aware permission middleware), P07-F6 (feature keys reconciled), Prompt 07 stub `FailClosedFeatureGate` (wired in 08).
