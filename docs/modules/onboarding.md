# School onboarding, platform console and support access (Prompt 12)

Modules `app/Modules/Onboarding` and `app/Modules/PlatformAdmin`. Design: ADR 0017. Decisions: `docs/decisions/2026-12-02-prompt-12-decisions.md`. Requirements: GEO-04, GEO-05, PLT-01, PLT-02, PLT-03, TEN-09, AUZ-05.

## Workflow (§8.5 Figure 6)

| Status | Who | What happens |
|---|---|---|
| Draft | `onboarding.manage` (or a public application, Prompt 33) | The record can be changed. An application only ever creates a Draft |
| Waiting for approval (Submitted) | `onboarding.manage` | The whole profile must be complete and valid. The record is locked |
| Approved / Rejected | `onboarding.approve`, **never the preparer or submitter** (D12-1) | Rejected is final. The applicant contact is told (log-only until Prompt 18) |
| Setting up (Provisioning) | `tenant.provision` | The queue runs the 12 steps. A stopped run is resumed from the record page |
| Set up (Provisioned) | — | The school exists; its administrator was invited |

A similar name in the same district shows a "possible duplicate" warning; it never blocks (Q-026).

## What provisioning creates (§9.9, AC2)

| §9.9 artefact | Where |
|---|---|
| Tenant registry record | `tenants` (key `s` + code, `school_code` → `schools.code`) |
| Dedicated database | `alt_tenant_s<code>`, its own MySQL user (Prompt 05) |
| Default academic structure | **Pending until Prompt 15** (Q-027): nothing is invented |
| Default roles and permissions | School catalog and role templates (Prompt 07) |
| Plan features | The record's plan; base features always on; no module switched on |
| Onboarding profile with county/district | `school_profiles`, `school_profile_levels`, `principal_contacts` |
| Currency and numbering defaults | Tenant `school_settings` (`currency`), `document_number_patterns` |
| Initial SMS allocation | **Pending until Prompt 18** (Q-124): instruction only, no quantity |
| Grading and promotion rules | **Never created**: the school approves its own (checklist item, enforced in Prompt 22) |
| Student ID sequence, setup checklist, unpublished public profile | Tenant `student_id_sequences`; `setup_checklist_items`; `school_profiles.public_profile_status` |
| First School Administrator | Tenant `users` with `activation_required`, invited by email |

## Screens

| Route | Permission |
|---|---|
| `platform/onboarding` (list, new, record, edit, photos) | manage / approve / provision; photos: `onboarding.contacts_view` |
| `platform/console` (schools, school page) | manage, approve, provision, support or lifecycle |
| `platform/console/lists`, `/change-requests` | `onboarding.manage` |
| `platform/console/monitoring` | `tenant.provision`, `backup.manage` or `tenant.lifecycle` |
| `platform/console/audit` | `audit.view` |
| `platform/console/configuration` | `admins.manage` or `audit.view` (read-only) |
| `platform/support`, `platform/support/{session}` | `support.access` |
| `school/profile` | school `profile.request_change` |
| `school/support-access` | school `audit.view` |
| `{platform,governance}/activate/{token}`, `school/activate/{code}/{token}` | possession of the link |

## Change requests (§8.5, PLT-03)

The school asks (new Principal, name, address, category, levels, estimated enrolment, or something else). AfroLandTech applies or declines with a reason; a name change also needs `registry.manage`. Each step is in the platform log, the school's log and the profile history. A new Principal closes the previous contact row (dated history).

## Support access (AUZ-05)

Started from the school page with a reason (≥ 10 characters) and a length (1–120 minutes, default 30). Read-only; never welfare, clinic, discipline or HR disciplinary records (Q-075). Ends when the person ends it or on time (`support:close-expired`, every minute). Start, end and expiry are in both logs; the school sees them.

## Transfer directory (§8.5, Prompt 28)

`TransferDirectory::search()` returns only name, code, county and current district of active schools, from central data.
