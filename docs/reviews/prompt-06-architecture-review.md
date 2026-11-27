# Prompt 06 — Architecture review (chief-architect)

- **Subject:** ADR 0009 (`docs/adr/0009-identity-model.md`, status Proposed, implementation recommendation) and the Prompt 06 diff, branch `prompt/06-authentication-mfa`, commit `6d37c4e` (`git diff main...HEAD`).
- **Date:** 27 November 2026
- **Authority:** `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` (read only, text extracted to stdout). Sections read: §9.2, §9.2.1 (incl. the cross-school access rule), §14.6.1, §14.6.3, §16.1, §16.1.1, §16.2, §16.3, §18.3, §18.4, §18.5, §22.1, §33.6, D-01, D-61 (§26.0 record and §32 register).
- **Also read:** `planning/prompts/PROMPT_06_AUTHENTICATION_MFA.md`, `PROMPT_07_AUTHORIZATION_DOMAINS.md`, ADR 0008, `docs/database/data-ownership.md`, `docs/decisions/open-questions.md` (Q-005, Q-057, Q-072–Q-078; working-tree version), `docs/decisions/2026-11-27-prompt-05-decisions.md`. Code: `Authenticator`, `SignIn`, `SchoolScope`, `SchoolIdentifier`, `SchoolUserProvider`, `LoginEvents`, `DomainSwitch`, `GovernanceIdentityLink`, `IdentityAdministration`, `DeviceControl`, `MfaRequirement`, `Role`, `EnforceSession`, `AuthSession`, `ResolveTenant`, the central and tenant identity migrations, `tests/Arch/CentralTableAllowListTest.php`, `tests/Feature/Identity/DomainSwitchTest.php`, `tests/Acceptance/Prompt06/Ac1…`.
- **Requirements:** AUT-01, AUT-02, AUT-03, AUT-04; groundwork AUZ-01, AUZ-02; SEC-01, SEC-03, SEC-04, SEC-10; TEN-01, TEN-03, TEN-06, TEN-11.
- **No code was changed by this review.**

## Verdict

**APPROVED WITH CONDITIONS.** The design is compliant with §9.2/§9.2.1, §14.6.1, §16.3, §18.3, §18.5 and D-61, and changes no confirmed decision. **ADR 0009 may be set to Accepted once conditions C-1 and C-2 are met** (both are documentation only and need no code change). C-3 to C-9 are carried to the named prompts and do not block the merge of Prompt 06.

Two items that need the record, not a redesign:
- The Principal model (two accounts joined by a verified link) differs from the literal wording of §16.3 ("a user account can hold roles in more than one domain … the Principal holds school and governance roles"). It is legitimate only because AfroLandTech answered Q-074. That answer has to be on the record before the ADR is accepted (A-1, C-1).
- ADR 0008 (Accepted) still says the school is identified only from the authenticated user's membership. Prompt 06 adds two more sources and changes how long the school stays resolved during a Livewire update. ADR 0008 has to be amended (A-2, C-2).

Tests: I tried `make isolation` twice. Both runs failed for environmental reasons, not on assertions: the first collided with a concurrent migration on the shared `alt_central_testing` database ("table already exists"), and the second could not create the test stack (`sms20-test-redis-1` container name already in use by another run). **I have no test result of my own**, so this verdict rests on design and code reading. The Prompt 06 acceptance evidence must be stored in `docs/evidence/PROMPT_06/` (the folder does not exist yet) before the prompt is reported complete (governance rule 6).

## §33.2 foundations checklist

| Foundation | Result |
|---|---|
| Database-per-school; no school-operational table in central DB | PASS. School identities, roles, MFA, sessions and login events are in tenant migrations. Central tables hold only platform/governance identities, the §14.6 device registry and the link record (A-3) |
| Learner IDs generated only centrally | n/a |
| Codes/IDs permanent strings | PASS. ULIDs, `opaque_ref` char(26), school code matched as a string |
| Append-only histories | PASS. `login_events`, `central_login_events` and `device_status_history` are protected by model and triggers |
| Authorization server-side | PASS for this prompt's scope. `EnsureMfa`, `EnforceSession`, `EnsureDeviceAllowed` and `RequiresRecentAuth` run server-side, and a route-coverage test exists. Interim authority: A-7 |
| Four separate domains | PASS with follow-up A-5. Separate guards, route prefixes, central `domain` column; explicit, audited switch |
| Billing separation (D-71) | PASS. Security SMS is tagged `platform_security` and is never charged to a school (Q-057) |
| No binary files in MySQL | PASS. QR codes are rendered server-side as SVG and not stored |
| Governance from snapshots | n/a |
| Deactivation never deletes data | PASS with note A-12 |
| No invented values | PASS. Numeric values are IMPL-REC platform configuration (Q-072). The SMS gateway is fake until Prompt 18 (EV-10) |

## Findings

### Blocking (documentation; no code change needed)

**A-1. The AfroLandTech answers ADR 0009 relies on are not on the committed record.** (§16.3, governance rules 2–3)
ADR 0009 says the answers to Q-074, Q-073, Q-057, Q-072, Q-076 and Q-078 are "recorded in `docs/decisions/2026-11-27-prompt-06-decisions.md`". That file does not exist. The answers appear only as uncommitted edits to `docs/decisions/open-questions.md`. Two parts of the ADR depend on them:
- The two-account Principal model departs from the literal §16.3 sentence, which speaks of one account holding roles in two domains. It is a valid implementation only because AfroLandTech answered Q-074 ("one identity per person per school; the Principal's central account links to the school account").
- The reset-authority rule (A8) uses "same or higher level" (A-8).

Until the record exists, the ADR reads as a silent reinterpretation of §16.3. Fix: C-1.

**A-2. ADR 0008 conflicts with ADR 0009.** (§18.4, TEN-03, TEN-06; ADR 0008 rows 3, 5, 6, 7)
ADR 0008 row 5 says the school is identified only from the authenticated user's membership, "never from URL, header, cookie or form". Prompt 06 adds two sources and one lifetime change:
- **Sign-in:** the school code typed in the form selects the school (`SchoolScope::tenantForCode`, Q-074). This is pre-authentication, enumeration-safe, and opens only that one school through the resolver with the SubscriptionOnly gate. The resulting session is then bound to the school (row 6).
- **Domain switch:** `DomainSwitch::toSchool` takes the school from a verified central link record.
- **Livewire update:** `ResolveTenant` keeps the school resolved until the request terminates (A18), instead of wrapping `$next`.

All three are acceptable (see A-4 and A-6). None of them is a cross-tenant identifier in the §18.4 sense: no tenant is active when the code is read, and a second school in the same request is refused. But an Accepted ADR must not contradict the code. Fix: C-2.

### Non-blocking

**A-3. Q1, data placement: PASS.** (§9.2, §9.2.1, §14.6.1)
- `central_users`, `central_roles`, `central_user_roles` and the central MFA, recovery, session, login-event and password-reset tables belong to Domains 1–2 (§16.3). They are covered by §9.2 "other AfroLandTech platform-level records" and §9.2.1 "Education officer assignments and scope history / Platform administrator privileges". They hold no school operational data.
- `devices` and `device_status_history` are named explicitly in §9.2 ("device registry (Section 14.6)") and §14.6.1 ("Device records live in the device registry in the central platform database … reference users by an opaque identifier"). The columns match the §14.6.1 table, store no IP, and keep `Device::COLUMNS` under test.
- `governance_identity_links` holds a central user ID, a tenant reference and the school account's opaque reference, with no name, email or role data. This follows the same pattern §14.6.1 sets for the device registry, so it is within §9.2.1 ("never centralizes a school's operational records").
- A school sign-in with an unknown code is logged centrally with `user_id` null.
- **Documentation corrections** (carried in C-2):
  - `docs/database/data-ownership.md` row D4 says the link is "CDB + SDB", but the implementation is CDB only.
  - Row A4 and the line-258 note (`users` "redesigned in Prompt 06") are out of date.
  - In `tests/Arch/CentralTableAllowListTest.php`, the justification for `central_users` cites `§9.2 "platform users"`, which is not wording from §9.2. It should cite "other AfroLandTech platform-level records" (§9.2) and §16.3 Domains 1–2.
  - The comment on `central_login_events.tenant_id` ("School sign-ins whose school could not be resolved") does not match `LoginEvents::record`, which never sets that column. Either drop the column or fix the comment (code owner, Prompt 07 or later).

**A-4. Q2, the governance link and `DomainSwitch::toSchool`: not a fifth cross-tenant path.** (§9.2.1 cross-school access rule, TEN-11, Q-005)
- The §9.2.1 rule governs platform services that *read across tenants*, that is, move one school's data to the platform or to another school. `toSchool` does neither. It opens exactly one school, the one named in a verified link owned by the signed-in person. It goes through the Tenant Database Resolver (`SchoolScope::run`, SubscriptionOnly gate), and it loads only that person's own staff account in order to sign them in. That is the same per-request resolution as a school-code sign-in, with the link replacing the password step, and the destination's own second factor is still required (D-61).
- Classification: **ordinary per-request single-school resolution**, not a fifth service. It needs no `CrossTenantGateway` entry. It is audited in both the school and the central log (§16.3).
- Storing only the opaque reference is the correct minimum.
- Gaps for Prompts 07/12 (C-4):
  - (a) How a platform administrator obtains `school_user_ref`, and confirms that it names a staff account holding the Principal role, is not designed. A platform→school lookup is a Q-005 class (a) audited platform operation, or else the school must initiate it. Today `verifyLink` checks only maker ≠ checker, not the school side.
  - (b) There is no revocation path. The `REVOKED` constant and `revoked_at` column exist but no method uses them, so a departed Principal's link stays verified. `toGovernance` and `toSchool` do not re-check that the school account still holds the Principal role.
  - (c) The unique key is (`central_user_id`, `tenant_id`), so one governance user can have several verified links, and `toSchool` takes `->first()`, which is not deterministic.

**A-5. After a switch, the source domain stays signed in.** (§16.3 "switching domain is explicit in the interface and recorded in the audit log")
`DomainSwitch` calls `SignIn::start` for the destination guard but does not sign out the source guard. Both guards then live in one session, so later moves between `/school/*` and `/governance/*` need no switch and leave no audit record. I found this by reading the code; no test proves it either way.
Signing in separately to both domains, each with its own password and second factor, is legitimate. So this is not a breach of domain separation, because guards, routes and policies stay separate. It does weaken the "explicit, recorded switch".
Recommendation (IMPL-REC): a switch ends the source guard's state in that session, so that every crossing is an explicit, audited switch. Add a test. Carried to Prompt 07, which owns the domain middleware (C-5).

**A-6. Q3, the `ResolveTenant` Livewire change: acceptable.** (§18.1, TEN-03, TEN-06; ADR 0008 rows 3 and 7)
The change keeps every Prompt 05 invariant:
- the same resolver, purpose and status gate;
- a per-request context;
- a second, different school in the same request is refused with 403;
- the connection still refuses statements once the context no longer names the school (row 3);
- the context is cleared when the request terminates;
- the session binding (row 6) is unchanged.

It fixes a real latent defect: a Livewire action ran after the school context had closed. One condition: it relies on the PHP-FPM request lifecycle (one request per process). If a long-running runtime (Octane, Swoole or FrankenPHP worker mode) is ever adopted, this middleware must be re-reviewed (ADR 0001). ADR 0008 should be amended (C-2). The `ResolveTenant` class docblock is still accurate for the middleware itself, which never reads the school from input.

**A-7. Q4, interim `admin_level` authority: acceptable as fail-closed interim, with a hard condition.** (§16.1, §16.1.1, §16.2, §18.5)
- Today it is safe:
  - nothing seeds a role with an `admin_level`;
  - `identity:create-user` assigns only existing roles;
  - `DeviceControl::*`, `DomainSwitch::requestLink` and `verifyLink` have no route (tests only);
  - the one routed use, `IdentityAdministration` via `AccountController::administer`, also needs MFA and recent re-authentication.
- In principle, however, "holds a role with an `admin_level`" is a general administrator attribute. §16.1 says "holding one (for example, SMS allocation) never implies another", and §16.2 says "… device revocation are segregated permissions, never implied by general administrator roles". `admin_level` therefore must never become the authority for device block/revoke or link management.
- Condition C-3: Prompt 07 replaces these checks with the individually granted platform permissions (device control, identity management, governance-link management), keeping `admin_level` at most as the Q-073 hierarchy comparison for resets, **before** any role is seeded with an `admin_level` and before any route reaches these services.

**A-8. Q5: the reset rule says "same or higher" while the original safe default said "higher-level".** (§18.5, Q-073)
§18.5 requires only "an authorized administrator other than the user", audited. ADR A8 (`>=` the target's level, same domain, different person, reason, re-authentication, audit, notice) satisfies it either way, so this is not an architecture violation. However, the Q-073 row's original safe default read "a different, higher-level administrator", and the recorded answer reads "same or a higher level". The decision record (C-1) must state exactly which rule AfroLandTech approved. If the answer was "higher-level", `IdentityAdministration::mayAdminister` must use `>`.

**A-9. Q5: no confirmed decision is changed or reinterpreted.** (D-61, §18.5, §22.1, D-11, D-01)
- **D-61:** every central identity always requires MFA (platform staff, governance officers, including the Principal's reporting identity). The school D-61 baseline keys are forced to `requires_mfa` on save. The list lives in platform configuration (§22.1: platform-standard, not school-configurable). Adding `vice_principal_academics` is stricter (Q-073) and allowed.
- **A6:** no remember-device for any role is stricter than Prompt 06 asks and is a legitimate IMPL-REC.
- **A13:** the remote breach check (k-anonymity range query) is an optional third-party call. It is not a D-01 issue, since D-01 concerns Ministry dependencies, and it fails open to the local list, so no workflow depends on it. Recommend listing it in the integration/risk register as an optional external service that AfroLandTech can switch off (`ALT_PASSWORD_BREACH_REMOTE`).
- Hardening (C-6): the D-61 key list is enforced only through config plus an Eloquent `saving` hook. Add a test that pins the configured keys to at least the D-61 categories, so a config edit cannot silently weaken D-61. Prompt 07 should derive and enforce `requires_mfa` in one place that a raw update cannot bypass.

**A-10. Coherence with Prompt 07.** (§16, Prompt 07 tasks 1–2 and data model)
Prompt 07's data model lists `central_roles`, `central_user_roles`, `roles` and `user_roles` as tables it creates, and names its ADR "0009". With ADR 0009 A2 this is coherent only if Prompt 07:
- (a) adds columns and tables through new migrations, extending rather than recreating;
- (b) puts `requires_mfa` on permissions as planned and derives the role flag from it, together with the D-61 key rule;
- (c) checks at the database or service level that a central role's domain equals the user's domain (today only `identity:create-user` filters by domain);
- (d) uses ADR **0010**.

Prompt 07 line 49 ("No other account may hold roles in more than one domain") is satisfied structurally by the split model: a central account has exactly one `domain`, and school accounts cannot hold central roles. Carried as C-7.

**A-11. Operational gaps, no invention needed now.** (§18.5, §16.3)
- With "same domain" resets, platform staff cannot reset a governance officer's factor, so a governance-domain administrator must exist.
- The last Super Administrator cannot be reset by anyone.
- Prompts 38/43 must define a break-glass procedure that keeps "other than the user" and audit. Do not add a self-service path. Carried as C-8.

**A-12. Cascading deletes on identity children.** (§33.2 "deactivation never deletes data", §18.1)
`central_users` → `governance_identity_links`, sessions, recovery codes and role links all use `cascadeOnDelete`. The same applies to the tenant `users` children. No delete path exists today, since suspension is the control (§14.6.3), and the audit log keeps the history. Recommend `restrictOnDelete` for `governance_identity_links`, and making sure that D-41/§9.10 retention (Prompts 13/30) anonymises rather than deletes. Carried as C-9.

## Conditions

| # | Condition | Before |
|---|---|---|
| **C-1** | Create and commit `docs/decisions/2026-11-27-prompt-06-decisions.md`, recording AfroLandTech's answers to Q-074, Q-073, Q-057, Q-072, Q-076 and Q-078 (D6-1…D6-4) with the date and the exact approved wording. It must explicitly cover: the Principal as two linked accounts (the §16.3 implementation), school-code sign-in, and the reset rule "same or higher" vs "higher" (A-8). Commit the `open-questions.md` answers. | ADR 0009 → Accepted; Prompt 06 merge |
| **C-2** | Amend ADR 0008 with a dated note "amended by ADR 0009". Row 5: the school is identified from the session-bound membership, plus (i) the typed school code at sign-in, pre-authentication and enumeration-safe, and (ii) a verified governance link at the domain switch, always through the resolver. Rows 3/7: Livewire updates keep the school resolved until the request terminates, a second school is refused, and the PHP-FPM lifecycle is assumed (A-6). Update `data-ownership.md` rows A4/D4 and the line-258 note, and the allow-list citation (A-3). | ADR 0009 → Accepted; Prompt 06 merge |
| C-3 | Replace the interim `admin_level` authority in `DeviceControl`, `DomainSwitch` (link management) and `IdentityAdministration` with segregated, individually granted permissions (§16.1, §16.2). No role may be seeded with an `admin_level`, and no route may reach those services, until this is done. Add a test. | Prompt 07 |
| C-4 | Governance link lifecycle: school-side confirmation that the reference is a staff account holding the Principal role (via a Q-005 class (a) audited platform operation, or school-initiated); a revocation method; a re-check of the Principal role at switch time; at most one verified link per governance identity, or an explicit choice. | Prompt 07 (link rules), Prompt 12 (console) |
| C-5 | Decide and test the domain-switch semantics: the recommended rule is that the switch ends the source guard, so every crossing is explicit and audited (§16.3, A-5). | Prompt 07 |
| C-6 | A test pinning the D-61 school role keys. `requires_mfa` derived and enforced in one place that a raw update cannot bypass (A-9). | Prompt 07 |
| C-7 | Prompt 07 extends the four role tables (no recreation), derives the role MFA flag from privileged permissions, enforces the role-domain match and uses ADR 0010 (A-10). | Prompt 07 |
| C-8 | Break-glass second-factor reset procedure for the last Super Administrator and for the first governance administrator: other than the user, audited, never self-service (A-11). | Prompts 38/43 |
| C-9 | `restrictOnDelete` on `governance_identity_links`; identity retention by anonymisation, not deletion (A-12). | Prompts 07 / 13 / 30 |

## Items for AfroLandTech

None new. The only open point is the wording check in C-1/A-8, where the record must state the reset rule AfroLandTech actually approved.

## Sign-off

chief-architect, 27 November 2026: **ADR 0009 approved with conditions.** Once C-1 and C-2 are committed, the ADR status may be set to **Accepted** ("Approved by: chief-architect, 27 November 2026; review: docs/reviews/prompt-06-architecture-review.md"). This sign-off is not a claim that Prompt 06 is complete. Completion still needs passing acceptance tests with evidence in `docs/evidence/PROMPT_06/` and the code and security reviews (governance rule 9).
