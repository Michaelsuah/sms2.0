# Prompt 18 — architecture review

Reviewer: chief-architect (independent agent), 10 December 2026, against the uncommitted branch `prompt/18-notification-engine-sms`. The report is copied verbatim. The resolution of each finding is in `docs/evidence/PROMPT_18/REVIEW_RESOLUTION.md`.

---

**Verdict: PASS WITH CONDITIONS.** Prompt 18 changes no confirmed decision. The conditions are module-boundary hygiene and the accuracy of ADR 0023. None is a data-placement or decision violation.

**Basis of the review.** I read the digest (§3 / §9.2, §9.2.1), the prompt's § mapping, the session decisions, ADR 0023 and the code. The repository hook blocks any command that names the .docx next to an output step, even read-only `zipfile` to stdout. So I could not quote the §12.x text directly, and §12 citations come from the prompt and the digest. I ran no tests and wrote no files.

**Requirements covered:** NOT-01, NOT-02, COM-04, COM-05, SMS-01–SMS-05, INT-01.

### Compliant (no action needed)
- **Data placement (§9.2, §9.2.1).** Message bodies, rendered text and encrypted addresses are only in tenant tables (`database/migrations/tenant/2026_12_10_100001_create_notification_tables.php`). The central `sms_credit_ledger`, `sms_reservations` and `sms_provider_messages` hold references and quantities, with no content and no numbers. All are on the central allow-list (`tests/Arch/CentralTableAllowListTest.php:121-131`). No cross-tenant read path is added. Delivery reports go to the school named by `sms_provider_messages.tenant_id`, which is a routing key, not a read of another school's data.
- **`platform_notification_*` / `platform_sms_*` in central: compliant as an IMPL-REC.** Platform users, governance users and applicants are central principals (§9.2 lists onboarding profiles and governance assignments as central) and have no school database. These tables are not school-operational. The store is chosen by notification type (`NotificationEngine.php:490-492`), and school-addressed notices, including lifecycle and offboarding ones, go through `raiseFor` into the school store. Correctly labelled as an IMPL-REC, not a product decision.
- **Platform account in the same ledger (D18-2 / D6-3):** compliant IMPL-REC. It is one append-only rule, and the single platform row is seeded in the migration, which avoids a race over a NULL `tenant_id`.
- **`sms_reservations` as its own table:** an option the prompt explicitly allows (§5 of the prompt). Recorded in ADR §4/§10.
- **D-29:** no expiry entry type and no expiry column; tested (`Ac3LedgerTest.php:37`). Append-only is enforced in two layers: the model, plus MySQL triggers on `sms_credit_ledger` and `sms_capacity_purchases`.
- **D-30:** consumption is recorded on provider acceptance. The post-acceptance refund is gated by `alt.sms.refund_undelivered_after_acceptance = false` (`config/alt.php:456`, `CreditLedger.php:276`) until EV-10.
- **D-31 / D18-1:** 500 is a central setting the platform can edit. The term comes from the `AcademicCalendar` API (`EmergencyTerms.php:7`), which respects ACS-06. Recovery and carry-forward are in place.
- **D-32 / EV-10:** money is a manual `decimal(19,4)` plus currency, never computed and no float. Orange is refused by `SmsProviders` and `OrangeSmsProvider::send()`, and no API details are invented. The Fake provider refuses outside local and testing (`FakeSmsProvider.php:37-46`).
- **Feature keys:** `sms`, `sms.emergency` and `results.parent_grade_change_sms` are separate (`FeatureCatalog.php:107,122,123`).
- **Server-side authorization:** class scope is enforced in `SmsSending.php:75-79,157`.

### Findings

1. **Module boundary (§9.11.6 pattern, ACS-06 precedent in ADR 0022 §2) — condition.**
   - Where: `app/Modules/Notifications/Recipients/SchoolDirectory.php:71,80,91,102` and `Engine/DeliveryRunner.php:250`.
   - What: these query tables owned by other modules directly: `users`, `guardians`, `student_guardians`, `enrollments`, `class_sections` and `staff`. A `Staff\Api\TeachingStaff` API already exists and is bypassed.
   - More of the same: `NotificationEngine.php:477` reads Onboarding's `onboarding_records`, and `Livewire/Platform/SmsCreditsConsole.php:162` reads `tenants` and `schools`.
   - Why it is not a FAIL: all reads stay in the same tenant and are read-only. But the ADR does not record them, and nothing stops a later schema change in Guardians or Enrollment from silently breaking who receives messages.
   - Required fix:
     - Before merge, add a section to ADR 0023 listing each foreign table read, marked read-only, as an [IMPL-REC] exception.
     - Before merge, add an arch or contract test that pins that allow-list and forbids writes from `Notifications` to those tables.
     - As a follow-up, move to read APIs in Guardians, Enrollment, Classes and Staff, starting with `Staff\Api` now that it exists.

2. **ADR 0023 §2 is factually wrong about the ledger — condition.**
   - It says the ledger holds "quantities only: account, entry type, quantity, module, sender id, message reference and term."
   - The migration (`2026_12_10_000001...php:45-66`) also has `reason` (free text), `reference`, `agreed_amount`/`agreed_currency`, `billing`, `actor_type`/`actor_display` (a person's name), `reservation_id` and `related_entry_id`.
   - Fix: correct the list. State that "no message text or phone numbers" is the guarantee, and that `agreed_amount` is AfroLandTech commercial data recorded centrally (D-32), not school finance (D-71 separation holds).
   - Also: the ADR says the triggers cover only `sms_credit_ledger`; they also cover `sms_capacity_purchases`.

3. **`fake_sms_outbox` sits in central and holds school message text (encrypted) — condition (document it).**
   - The migration creates the table in every environment, including production. The only guarantee is the runtime environment check, and ADR §2 lists the table without this caveat.
   - Fix: state in the ADR that the table is never written outside local and testing, and cite the test that proves the production refusal. If Ac5 does not already assert it, add that assertion.
   - Optional [IMPL-REC]: skip the migration in production.

4. **Undocumented implementation recommendations — condition.**
   - Where: `config/alt.php:443-444`.
   - What: `max_segments = 6` (a sender limit tagged [REC] in config) and the default `sends_per_minute = 20` used in `SmsSending.php:98`. Neither appears in ADR 0023 as an [IMPL-REC] with its value.
   - Fix: add both to ADR §6 and include them in Q-156 so AfroLandTech can confirm them. They are send limits, not product decisions.

5. **Rest of the ADR — PASS.** The other checked claims match the code:
   - The 20-process / 50-credit concurrency test giving 12 sent and 8 refused.
   - `sms:reconcile` at 01:30 and `notifications:dispatch-scheduled` every minute.
   - Delivery reports: 404 for unknown providers, 403 without a valid HMAC.
   - Segment sizes 160/70 and 153/67 (D18-3).
   - The emergency allowance default of 500.
   - The renumbering to ADR 0023 (N18-1).

6. **Silent decision change — none found.** D18-1 to D18-7 are recorded as AfroLandTech session answers with their Q references. Q-156 is open, with editable defaults as the interim behaviour. EV-10 and EV-11 stay gated, and initial allocation is manual with no quantity in code.

### Conditions for sign-off
Before merge: findings 1 (ADR record and contract test), 2, 3 and 4. They are documentation and test only, with no change to product behaviour. After that, the verdict becomes PASS; record it in `docs/reviews/`. The move to module read APIs (finding 1, last step) can be a numbered follow-up, P18-F5.

**Needs an AfroLandTech decision:** none new beyond Q-156, which should now also cover the `max_segments` and `sends_per_minute` defaults.

Key files:
- /home/afrolandtech/projects/sms2.0/docs/adr/0023-notification-engine-sms-credits.md
- /home/afrolandtech/projects/sms2.0/app/Modules/Notifications/Recipients/SchoolDirectory.php
- /home/afrolandtech/projects/sms2.0/database/migrations/central/2026_12_10_000001_create_sms_credit_tables.php
- /home/afrolandtech/projects/sms2.0/database/migrations/central/2026_12_10_000002_create_fake_sms_outbox_table.php
- /home/afrolandtech/projects/sms2.0/config/alt.php

---

## Addendum: sign-off after the conditions (11 December 2026)

The same chief-architect agent re-checked the four conditions, read-only, against the uncommitted branch. Its first re-check found finding 4 half done: the `open-questions.md` Q-156 row did not name the two send limits. It also noted that `NotificationsForeignTablesTest` sees only query-builder calls, not the other modules' Eloquent models (`Identity\Models\SchoolUser`, `Classes\Models\ClassLevel`). Both points were fixed: the Q-156 row now names the limits, and the models gap was folded into P18-F5. The second re-check, copied verbatim in its essentials:

> **Final verdict: PASS.** All four sign-off conditions for Prompt 18 are met.
> 1. Finding 1 (module boundary, §9.11.6 / the ACS-06 precedent): met. ADR 0023 §2a and `tests/Arch/NotificationsForeignTablesTest.php`; P18-F5 now also covers the other modules' Eloquent models the test does not see, with an owner and a deadline (before Prompt 29).
> 2. Finding 2 (ledger wording in ADR §2/§3, §9.2.1, D-32/D-71): met.
> 3. Finding 3 (`fake_sms_outbox` in production): met, in the ADR and the first test of `Ac5ProviderGateTest.php`.
> 4. Finding 4 (implementation recommendations not written down): met. The Q-156 row (`docs/decisions/open-questions.md`) asks about both send limits; its interim column gives 20 sends per school per minute (`alt.sms.sends_per_minute`) and 6 parts per message (`alt.sms.max_segments`), labelled IMPL-REC with a reference to ADR 0023 §6.
>
> No confirmed decision (D-28…D-32, D6-3) is changed. The open follow-ups are P18-F1 to P18-F5, and Q-156 is still waiting for an AfroLandTech answer.
>
> Caveat: it covers the design and the documents only. Prompt 18 is complete only when the `make test` run passes and its evidence is stored in `docs/evidence/PROMPT_18/`.
