# PROMPT 27 — Academic documents, issued document registry, central verification index, document portal and financial holds

## 1. Purpose
Implement official document issuance and verification:
- versioned templates, signatories and numbering
- immutable issued PDFs with SHA-256 checksums and high-entropy verification codes
- the expanded document set, with maker-checker for transcripts, diplomas and transfer certificates
- the central verification index holding only hashes and minimal metadata (D-51)
- public verification on school sites and centrally
- the graduate and transferred-student document portal (D-43, D-44)
- optional per-document-type financial holds, built but gated off for production (D-40)

## 2. Architecture sections to review
§10.4.10 (complete), §10.6.3 (complete), §15.4, §15.4.1–§15.4.3, §15.8, §9.2.1 (index contents), §9.10.6 (D-26 verification after offboarding), §18.1, §18.5, §18.6, §16.2 (hold and document permissions; signature images segregated), §17 (graduation and document issuance reports; financial hold reports), D-26, D-40, D-43, D-44, D-51.

## 3. Implementation objectives
- An issued document is an immutable stored copy and is never regenerated.
- Every issued document can be verified with minimal disclosure (status, type, number, issue date, school, masked name).
- Index rows contain hashes only.
- Retrieval works only with the student's credentials.
- Holds restrict only the release of document output, never records, transfers or legally required access.

## 4. Detailed tasks
1. **Template engine.**
   - Per document type: one or more versioned templates (layout, logo or crest, colours, letterhead, wording, placeholders from the student record, signature blocks, seal or stamp image, paper size and orientation (A4, Letter, certificate), and a pre-printed security paper flag).
   - Uses the PDF renderer from Prompt 21.
   - Signatories have titles and signature images with effective dates. **Signature and seal images are usable only inside rendering, never downloadable**, and are managed with a segregated permission.
2. **Numbering.** A per-type school pattern (prefix, type code, academic year, running sequence, e.g. `SCH-TR-2026-00045`), assigned by the server at issuance under a row lock. Never reused; voided numbers stay in the registry with a reason. Never offline.
3. **Expanded document set (§10.4.10 Version 1.3 table).** Report cards (Periodic, Final Yearly; from Prompt 21), academic transcript (finalized yearly results, vacation results per school config), letter of recommendation (authored; can be marked confidential), character/reference letter, transfer certificate (Prompt 28 calls it), enrollment certificate, attendance certificate (summary for a stated period), leaving certificate, examination statement, admission letter (Prompt 16 offers), graduation certificate/diploma (Prompt 22 graduates; batch generation as a tenant-aware job), clearance document, and other school-defined records. The school activates the types it issues.
4. **Approvals.** Defaults per the §10.4.10 Version 1.3 table, e.g. transcript and transfer certificate = Registrar + Principal; diploma/graduation certificate = Principal + configured signatories (maker-checker). Approvers are school-configurable (§22.1), but issuance and reissue of transcripts, diplomas and transfer certificates are always maker-checker (D-60, §18.5) and cannot be configured down to one person. Corrections and reissues of transcripts, diplomas, certificates and transfer certificates require maker-checker (D-60). A configurable second approval applies to the other types.
5. **Issued Document Registry (school DB).**
   - Number, type, student, issue date, issuer, approver, template version, stored PDF (FileStore) and SHA-256, verification code (≥ 16 characters, unambiguous alphabet, random; **stored hashed**, with plaintext printed only on the document and QR), and status (Issued, Superseded, Revoked with reason, Expired for types with a validity period).
   - A reissue creates a new entry and supersedes the old one.
   - Consume the Prompt 21 hook to flag "affected by a later grade change".
6. **Central verification index (D-51).**
   - On issue (and on status change), write to central `document_verification_index`: HMAC-SHA256 hash of the verification code, hash of the document number (with a platform pepper held in secrets), type, issue date, issuing school (code and name), status, and a masked student name **where appropriate** (masking config).
   - **Nothing else**: no PDFs, scans, grades, DOB, guardian data or records. Add a schema test that the column list equals the allowed list.
   - Index rows are Category 2 and survive offboarding until legal review sets an end date (D-26, EV-18).
7. **Public verification.**
   - School site `/verify` (resolves the tenant from the host; registry only) and central `/verify` (index only).
   - Input: QR scan or document number + verification code.
   - Result: status, type, number, issue date and school; on the school site the student's name, optionally partially masked per school setting (§15.4.1); on the central page the masked name as configured (§15.8). For superseded documents, a statement that a newer version exists. For offboarded schools, "issuing school is no longer active on the platform".
   - Never offers a download.
   - Protections (§15.4.3, §18.6): rate limits per IP and per code, increasing delays, temporary lockout, a bot challenge after repeated failures (presented to the person), identical error messages, enumeration monitoring alerts, HTTPS only, no personal data in URLs (use POST), short single-purpose sessions, and a verification history of time, outcome and coarse source only.
8. **Document portal (§15.4.2).**
   - Eligibility: students with Graduated or Transferred Out status; documents in Issued status that the school marked portal-eligible.
   - Credentials: Document Access ID and PIN, random, stored hashed, printed on an access slip (D-43 default). Optional SMS of the **Access ID only** to the guardian or graduate of record; the PIN is never in the same SMS. No AfroLandTech fee (D-44).
   - Sign-in: Access ID + PIN + DOB (+ an SMS one-time code if the school enables it, consuming credits).
   - Validity period and maximum uses; revoke and reissue.
   - Downloads serve the stored PDF stamped with the download date and QR, every download is logged and counted, and graduate portal accounts can be deactivated without affecting retrieval.
9. **Financial holds (§10.6.3), built but gated.**
   - Platform availability flag `financial_holds.available_in_production` **= false**, editable only after an EV-02 record exists.
   - Per-document-type school settings, all default Off: Periodic, Final Yearly, transcript, transfer certificate, portal downloads. Enabling needs the school's compliance confirmation (user, date, policy text or version).
   - Holds are placed only by authorized admins on individual students (the system can list students with balances, never auto-places). Place, review, release and exception all record user, reason, date, outstanding balance with currency, and affected types.
   - On balance clearance, prompt the admin to release.
   - Effects: blocks only the release, printing for issue, or portal download of the held types. Portals show "on hold — contact …".
   - **Never** alters grades, results, promotion, rank or the registry. **Never** blocks a transfer, transfer code verification, public authenticity verification, or legally required release (record released, hold stays recorded).
   - Dedicated permissions. Financial Hold Report.
10. **Reports.** Graduation and document issuance reports, and the financial hold report, through ReportOutput.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), security-engineer (mandatory: public endpoints, hashing), academic-rules-specialist (transcript content), financial-integrity-specialist (holds), livewire-frontend-engineer, code-reviewer.

## 6. Required skills
secure-documents, laravel-security, api-development, data-privacy, tenancy-isolation, pest-testing.

## 7. Required external tools
A PDF renderer, a QR library, a bot-challenge solution (self-hosted or privacy-respecting; chosen by ADR), Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/Documents/**`, `app/Modules/Verification/**` (central), `app/Modules/DocumentPortal/**`, `app/Modules/FinancialHolds/**`, templates, the access slip template, public pages, ADR 0018 (code formats and hashing, bot challenge), and docs.

## 9. Database changes
- Tenant: `document_types`, `document_templates`, `document_template_versions`, `signatories`, `signatory_images` (restricted file refs), `document_number_patterns` (used), `document_counters`, `issued_documents`, `issued_document_events`, `document_approvals`, `portal_credentials`, `portal_access_log`, `hold_policies`, `hold_policy_confirmations`, `student_holds`, `hold_events`.
- Central: `document_verification_index`, `verification_attempts` (coarse), `platform_feature_flags` (holds availability).

## 10. Security requirements
- High-entropy codes and credentials, hashed; constant-time comparison.
- Rate limits, lockout, bot challenge and enumeration alerts.
- Minimal disclosure.
- Signature images are not downloadable.
- Maker-checker for the listed types.
- Holds gated off in production (EV-02).

## 11. Tenant isolation requirements
- The school verification page reads only its own registry.
- The central index holds no school operational data.
- Portal credentials are tenant-scoped.
- Isolation tests for issuance jobs, downloads and verification.

## 12. Automated tests
- Numbering concurrency and no reuse.
- Immutability: no regeneration; a tampered PDF is detected by checksum comparison.
- Supersede and revoke flows.
- Index schema contains only allowed columns.
- Verification minimal output, with identical failure messages.
- Brute-force tests trigger delay, lockout and challenge.
- Portal sign-in with all factors, use limits, expiry and revoke.
- PIN never sent by SMS (test the notification payloads).
- Hold gate off in production config.
- A hold never blocks transfer verification or public verification.
- Hold doesn't alter records.
- Maker-checker for transcripts.
- Isolation.

## 13. Manual verification
Issue a transcript with two approvers, verify it via its QR code (which links to the school's verification page, §10.4.10) and by number + code on the central page, retrieve it through the portal as a graduate, then reissue and confirm the old one shows Superseded.

## 14. Acceptance criteria
- AC1: Templates, signatories, numbering and the full document set with the approvals in §10.4.10.
- AC2: An immutable registry with checksums. The index contains hashes and minimal metadata only (D-51).
- AC3: Public verification and the portal per §15.4/§15.8, with protections proven.
- AC4: Holds per §10.6.3, built and gated off for production (D-40).
- AC5: Security review passed. Isolation passes.

## 15. Dependencies on previous prompts
21, 22, 23 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, ADR 0018, a registrar guide "Issuing documents & access slips", a public help page "How to verify a document", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the protection test evidence.
