# Prompt 06 — per-role MFA test matrix (§33.6, D-61, Prompt 06 §12 and §18)

Each cell is a separate Pest case, run with the dataset `Identities::D61_CATEGORIES` (`tests/Fixtures/Identity/Identities.php`). Result: **PASS** in `test-output/pest/junit.xml` (commit 8aa2d94; 556 cases, 0 failed, 0 skipped). School categories use a real provisioned school database; their role is created with `requires_mfa = false` to prove the D-61 lock forces it on.

| D-61 category (§18.5) | Identity / role key | Refused before MFA (server) | Enrolment (TOTP) | Challenge at next sign-in | Recovery code (once) | Admin reset by another admin, audited |
|---|---|---|---|---|---|---|
| AfroLandTech platform staff | central, domain `platform` | PASS | PASS | PASS | PASS | PASS (central audit, domain platform) |
| Education governance officer | central, domain `governance` | PASS | PASS | PASS | PASS | PASS (central audit, domain governance) |
| School administrator | school, `school_administrator` | PASS | PASS | PASS | PASS | PASS (school audit) |
| Principal | school, `principal` | PASS | PASS | PASS | PASS | PASS (school audit) |
| Vice Principal (Academics) (Q-073/D6-2) | school, `vice_principal_academics` | PASS | PASS | PASS | PASS | PASS (school audit) |
| Finance user | school, `bursar` | PASS | PASS | PASS | PASS | PASS (school audit) |
| Finance user | school, `finance_staff` | PASS | PASS | PASS | PASS | PASS (school audit) |
| Payroll user | school, `payroll_officer` | PASS | PASS | PASS | PASS | PASS (school audit) |
| HR user | school, `hr_officer` | PASS | PASS | PASS | PASS | PASS (school audit) |

Column → test (in `tests/Acceptance/Prompt06/`):
- Refused before MFA: `Ac1…` "a D-61 user whose password is accepted is sent to MFA enrolment" and "before a second factor is verified every other route is refused on the server" (page → redirect to enrolment; JSON and POST → 403).
- Enrolment: `Ac1…` "enrolment with an authenticator code verifies the factor and opens the account" (10 recovery codes issued).
- Challenge: `Ac1…` "at the next sign-in the second factor is challenged and access is refused until it is passed" (wrong code refused; JSON 403 until passed).
- Recovery code: `Ac2…` "AC2 matrix: a recovery code signs in once for every D-61 category".
- Admin reset: `Ac2…` "AC2 matrix: another administrator of the same domain resets the second factor for every D-61 category, audited" (factors and codes removed, reason and actor in the domain's audit log, owner notified, next sign-in must enrol again).

Cross-cutting, also PASS:
- the D-61 flag cannot be switched off by save or raw update (`Ac1…` two tests);
- no remember-device (`Ac1…`);
- teachers optional and can skip (`Ac1…`);
- governance cannot sign in on platform pages (`Ac1…`);
- no self-service disable (`Ac2…`);
- reset refused for self, lower level, other school, other domain, no admin level (`Ac2…`);
- second-factor lockout across sign-ins (`tests/Feature/Identity/SecurityReviewFixesTest.php` S-1);
- browser E2E enrolment, platform staff and school administrator, desktop and mobile (`tests/e2e/auth-mfa.spec.ts`, `test-output/playwright/`).
