# PROMPT 28 — Student transfers and the Transfer Verification Service

## 1. Purpose
Implement the complete transfer lifecycle:
- the transfer packet snapshot, recorded consent, and high-entropy 30-day transfer codes (renew, reissue, revoke)
- platform-mediated verification through the Transfer Verification Service (one packet per valid code, cross-tenant service #1)
- manual verification for off-platform schools
- provisional admission and identity continuity
- public transfer status checking (D-57)
- non-blocking financial clearance

## 2. Architecture sections to review
§10.9 and §10.9.1–§10.9.8 (all), §15.9, §9.2 and §9.2.1 (index contents), §9.10.6 (D-27), §10.2.2 D (identity continuity), §10.6.3 (holds never block transfers), §18.1, §18.6, §25 (code guessing, cross-tenant exposure), §26.2 (age of majority, EV-04), D-27, D-57.

## 3. Implementation objectives
- Receiving schools verify codes through AfroLandTech **without any access** to the sending school's database. The service reads exactly one packet record linked to a valid code with recorded consent.
- Every attempt is audited in both schools and the platform.
- Financial clearance never blocks the transfer.

## 4. Detailed tasks
1. **Transfer out (sending school).**
   - Request (student, reason, destination: an on-platform school picked from the directory projection, or a named off-platform school).
   - Clearance checklist: financial clearance (balance, status or confirmation, recorded) plus school-configured items such as library or property.
   - Consent:
     - minor: parent or guardian
     - adult: the student, with age of majority calculated from the DOB on record; the age value is configurable with a documented source (EV-04)
     - the consent record stores date, person, relationship, method, recorder, supporting document and audit
     - consent can be withdrawn before the claim, which revokes the code
   - Packet review and approval by an authorized role.
   - Issue: transfer certificate (Prompt 27, maker-checker) + transfer code + **transfer reference number** (for status checks).
   - Student status becomes Transferred Out (record retained read-only).
2. **Packet (§10.9.2).**
   - A snapshot fixed at approval:
     - identification (name, DOB, sex, sending Student ID, guardians of record)
     - admission and enrollment history
     - finalized results and promotion outcomes per completed year, plus the current year's finalized results to date (or the transcript)
     - attendance summary per year/period (not daily registers)
     - conduct records only where policy treats them as transferable, reviewed before release (Discipline module, Prompt 36; until then the section is empty)
     - financial clearance status
     - the official transfer certificate PDF reference
   - **Never** included: health or clinic records, financial category, guardians' personal financial details, welfare.
   - Stored in the sending school DB. Later changes don't alter it.
3. **Codes (§10.9.3).**
   - Format `TRF-XXXX-XXXX-XXXX` with a check character, from an unambiguous alphabet. Random and high-entropy, never derived from IDs or sequences.
   - Valid for 30 calendar days (platform rule, not configurable).
   - Renew or reissue always produces a new code; old codes stay permanently invalid.
   - Expired, revoked and completed codes can never be reused. The index keeps their hashes and final status permanently.
   - Revoke anytime before the claim.
   - Printed on the certificate; optional SMS to the guardian (school setting; credits).
   - Codes and transfer references are hashed (HMAC with a pepper) in the central `transfer_verification_index` (issuing tenant, status, issue date, expiry).
4. **Transfer Verification Service (central; cross-tenant service #1).**
   - Input: code + student DOB.
   - Steps: hash lookup → check valid, unexpired, not revoked or completed → check that a consent record exists. If it doesn't, return only "consent pending".
   - Read **only** the packet row from the sending tenant via the resolver (audited). Return a preview.
   - The receiving school accepts → a new student record is pre-filled in the receiving DB (identity flow from Prompt 16 with the same Learner ID and a new Student ID; the sending Student ID and certificate number are stored as previous-school references).
   - Code status becomes Completed. The sending school is notified.
   - The receiving school can download the sending school's issued transfer certificate as a verified copy and generate its own transfer-in acceptance record (§10.9.5).
   - Every attempt (success or failure) is logged in both schools' audit trails and the platform audit.
   - Rate limits per receiving school and user, with lockout after repeated failures.
   - It never searches across schools and never returns any other record.
5. **Off-platform transfers.**
   - Out: consent as above; certificate and transcript with verification codes (verifiable publicly via Prompt 27).
   - In: a manual transfer-in record (sending school name and location, certificate number, uploaded scans, verification method, verifier, date), with status Pending Verification, Manually Verified or Verification Failed. Admission may proceed per school policy with the status visible.
   - These never use the platform index.
6. **Lifecycle completeness (§10.9.8).** The 13 steps, including identity confirmation (Learner ID + sending Student ID + DOB), accept or reject with a reason, provisional admission with a follow-up date, enrollment completion, and notifications to the guardian and both schools.
7. **Public transfer status (§15.9, D-57).**
   - Input: transfer reference + learner DOB (or the code).
   - Output: status only (Initiated, Awaiting Consent, Under Review, Issued — awaiting receiving school, Accepted, Rejected, Expired, Completed), sending school name, receiving school name where known, and last update date.
   - Never grades or packet contents; no searching or browsing.
   - Same anti-enumeration protections as Prompt 27.
8. **Suspension rule (D-27).** While the sending school is suspended or in offboarding, unexpired codes remain verifiable until their 30-day expiry, and no new codes are issued.
9. **Permissions.** Separate permissions: initiate, record consent, approve packet, manage codes (issue, renew, reissue, revoke; authorized admins only), verify and accept incoming. Per-school config: extra checklist items, approval roles, and SMS of codes.
10. **Transfer reports** (§10.9.7): out and in by period, school, consent and clearance status, and code status.

## 5. Required Claude Code agents
multi-tenancy-specialist (lead, cross-tenant service), security-engineer (mandatory), laravel-backend-engineer, livewire-frontend-engineer, code-reviewer, chief-architect.

## 6. Required skills
tenancy-isolation, laravel-security, secure-documents, api-development, data-privacy, pest-testing.

## 7. Required external tools
Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/Transfers/**` (tenant), `app/Modules/TransferVerification/**` (central), the public status page, UIs, docs, and `docs/security/transfer-threat-model.md`.

## 9. Database changes
- Tenant: `transfer_requests`, `transfer_clearance_items`, `transfer_consents`, `transfer_packets` (snapshot JSON + document refs), `transfer_codes_local` (status mirror, no plaintext), `transfer_in_records`, `manual_transfer_verifications`, `transfer_events`.
- Central: `transfer_verification_index` (hashes, tenant, status, dates), `transfer_status_records` (public status), `transfer_verification_attempts`.

## 10. Security requirements
- Codes and references are hashed and high-entropy.
- Only one packet read per valid code with consent.
- Rate limits and lockout.
- Audit in three places.
- The packet excludes sensitive categories.
- Holds never block (test).

## 11. Tenant isolation requirements
- This is the most sensitive cross-tenant path. Tests prove the service reads only the single packet row (query spy), cannot read other tables or other packets, and that a receiving user never obtains a connection to the sending DB.
- Wrong DOB, expired code, revoked code or missing consent → no data.

## 12. Automated tests
- Code entropy and format, including the check character.
- 30-day expiry (time travel); renew and reissue invalidate the old code; completed code can't be reused.
- Consent required; withdrawal revokes.
- Packet contents include and exclude exactly the right sections.
- The service reads exactly one row (spy).
- Audit entries in both tenants and the platform.
- Rate limit and lockout.
- Public status shows status only, with no enumeration.
- D-27 behaviour while suspended.
- Off-platform statuses.
- Identity continuity (same Learner ID, new Student ID).
- A hold doesn't block.
- Isolation.

## 13. Manual verification
Transfer a learner from demo1 to demo2 end to end: consent, code, verification, accept. Then check the public status with the reference and DOB.

## 14. Acceptance criteria
- AC1: The full lifecycle per §10.9.8 for on-platform, into-platform and out-of-platform transfers.
- AC2: Codes per §10.9.3, with consent per §10.9.4.
- AC3: The verification service reads one packet only, audited in three places, rate-limited.
- AC4: Public status per D-57.
- AC5: Financial clearance never blocks. Security review passed.

## 15. Dependencies on previous prompts
16, 27 Passed.

## 16. Conditions before proceeding
EV-04's configured age of majority must be recorded with its source before production.

## 17. Documentation updates
Module docs, the threat model, a registrar guide "Transferring students", a public help page, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the cross-tenant spy test evidence.
