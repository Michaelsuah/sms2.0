# ADR 0021 — Learner Identity Service, Student IDs, students, guardians and admissions

- Status: Proposed (Prompt 16). Accepted when the PR is merged by AfroLandTech.
- **Type:** implementation recommendation. It changes no confirmed decision (D-01…D-71). Every choice the document does not fix is marked **[IMPL-REC]**.
- **Date:** 8 December 2026 (Prompt 16). Session decisions D16-1 onward are in `docs/decisions/2026-12-08-prompt-16-decisions.md`.
- Requirements: LID-01 to LID-04, STU-01 to STU-04 (STU-05 enrollment is Prompt 17). Sections: §10.2, §10.2.1, §10.2.2 A–G, §10.2.3, §8.5, §9.2.1, §12.6, §14.4.2, §16.1.1, §18.5, §26.2 (EV-07), §33.6. Decisions: D-08, D-49, D-52, D-60 (row 3).

## 1. Context

Every learner has one permanent AfroLandTech Learner ID (`ALT-YYYY-NNNNNNNN`), held in the central Learner Identity Registry. Each registration at a school has its own Student ID (`CC-DD-SSSS-YY-NNNN`), held only in that school's database (D-08). The Learner ID comes from one network-wide sequence that never resets and is allocated in a locked central transaction (D-52). The Student ID is derived from the school's permanent codes **at issue time** (§8.5, D-52). Similar names or dates of birth never cause a match or a merge (§10.2.2 C, §33.6). Merges and corrections are two-person operations with unmerge (§10.2.2 G, §18.5, D-60).

## 2. Modules and data placement

| Where | What |
|---|---|
| `app/Modules/LearnerIdentity` (central) | Registry models; Learner ID allocator; matcher; the service (`LearnerIdentityService`); reviews, corrections, merges and unmerges; the platform review screens; the notifier contract |
| `app/Modules/Students` (school) | Students, Student ID generator, the registration flow, lifecycle, identifiers, previous schools, custom fields, the school's identity-change requests, school screens |
| `app/Modules/Guardians` (school) | Guardians and student links |
| `app/Modules/Admissions` (school) | Applicants and the review workflow |

**Central** (§9.2.1 "AfroLandTech Learner Identity Registry"; listed in `tests/Arch/CentralTableAllowListTest.php`):

| Table | Holds | Never holds |
|---|---|---|
| `learners` | Learner ID, join year, legal name parts, a normalized name key and phonetic key (for matching), date of birth, sex where recorded, status (active / merged / retired), merged_into | Grades, attendance, finance, health, welfare, discipline, guardians, addresses, photos |
| `learner_name_variations` | Known variations, with their source (registration, merge, correction) | — |
| `learner_registrations` | Tenant reference, school code at issue, Student ID, admission and departure dates, status (pending / active / departed), registration key, original learner when re-linked by a merge | Anything about what happened at the school |
| `learner_external_ids` | Issuing authority, number, verification method | Document scans |
| `identity_match_requests` | One row per match call: tenant, user, a hash of the fields (not the fields), candidate references, expiry, consumption | Names, dates of birth, phones |
| `identity_review_queue` | Possible duplicates to review: the two learners, the reason codes, status, outcome | — |
| `identity_corrections` | School requests and platform proposals for corrections, merges and unmerges: before and after values, reason, evidence note, approval request, status | — |
| `identity_merge_events` | Append-only history of merges and unmerges with everything moved, so an unmerge can restore it | — |

**School** (classified in `config/data_classification.php`): `students`, `student_identifiers`, `student_status_history`, `previous_school_references`, `guardians`, `student_guardians`, `custom_field_definitions`, `custom_field_values`, `applicants`, `applicant_reviews`, and the existing `student_id_sequences`.

**Guardian name and phone are not stored centrally [IMPL-REC].** §10.2.2 C lists them among matching fields, but §10.2.2 A lists the registry fields and does not include them. The service therefore matches guardian name and phone only against the calling school's own students and applicants. The `learner_identity` cross-tenant read path (TEN-11) stays **empty and fail-closed**: the service reads the central registry and the calling school only (Prompt 16 §11). Whether to match guardian phones across schools is Q-149.

## 3. Learner ID (LID-01, D-08, D-52)

- One counter row in `code_counters` with scope `learner_network`/`network`. `CodeAllocator` locks it with `SELECT … FOR UPDATE` inside the central transaction that inserts the learner. The issuance hold after a restore (Q-023) applies. The number is never derived from a count. Limit: 99,999,999 (eight digits).
- The counter row is created by the central migration, so the allocator only ever locks an existing row. Creating it on first use made parallel first registrations deadlock on the gap lock of the missing row; the Prompt 16 concurrency test found this.
- `ALT-` + join year + `-` + the number padded to eight digits, stored as `CHAR(17)` with a unique key. **Join year (as built; Q-152 asks AfroLandTech):** the year of the admission date entered at the learner's first registration in the network (2000 to next year), so an ID issued in December 2026 for a January 2027 admission reads `ALT-2027`. D-08 fixes the format, not the meaning of the year. The year is informative; the eight digits alone are unique.
- Rows in `learners` are never deleted, and the ID column is never updated (model guard). A merged learner keeps its row with status `merged` and `merged_into`. Its ID is never issued again, because the counter only moves forward.

## 4. Student ID (LID-03, D-52)

- `StudentIdGenerator` reads the school's code from the tenant registry **at issue time** and derives `CC-DD-SSSS` with the Prompt 10 `StudentIdPrefix`. `YY` is the last two digits of the admission year at this school; the full year is stored in `students.admission_year`.
- The sequence is `student_id_sequences` keyed by (prefix, admission year). The row is locked with `SELECT … FOR UPDATE` inside the **same school transaction that inserts the student**. A failure rolls back both, so there are no gaps and no duplicates. A missing row is inserted with `insertOrIgnore` by `StudentIdGenerator::prepare()` **before** the school transaction opens, in its own statement, so the transaction only ever locks an existing row (a locking read of a missing row takes a gap lock, and two registrars starting a new admission year at the same moment would deadlock). `next()` keeps the in-transaction fallback. The provisioning row from Prompt 12 (`admission_year` null) stays as the record of the prefix at provisioning.
- Redistricting gives the school a new prefix, which starts its own sequences. Issued IDs never change.
- **Width [IMPL-REC]:** a school setting (`students.student_id_width`), default 4, allowed 4–6, and it can only grow, so a number can never be printed shorter than one already issued. It is changed on the Student form fields page by a holder of `config.manage` (`StudentIdSettings::widen`, audited, serialised by a row lock). It applies to new IDs only. When the next number does not fit the width, registration is refused with a plain message to widen it. `CC`, `DD` and `SSSS` are never widened.
- Assigned only on the server. The offline flow (Prompt 30) receives IDs on synchronization (§14.4.2).

## 5. Matching (LID-02, §10.2.2 C)

`match()` accepts names and known variations, date of birth, sex, previous school code and previous Student ID, guardian name and phone, a presented Learner ID, and external identifiers. It returns "no likely match" or at most five candidates, each with:

- an opaque one-time **candidate reference**, valid only for this school and this match request, which expires after 30 minutes [IMPL-REC];
- masked details only: initials, birth year, the name of the most recent school (from the registry), and the reason in plain words.

At most five candidates [IMPL-REC].

It never returns another school's records, a Learner ID the registrar did not type, a full name, a date of birth or a Student ID of another school.

**Strength of a candidate.** A *reference match*: the Learner ID presented, the previous Student ID at the stated previous school, or an external identifier (authority + number). A *possible match*: the same normalized name (or a recorded variation) together with the same date of birth; or the same date of birth together with the same phonetic surname and first initial. Similar names or dates of birth alone are a possible match **at most**. Nothing in the matcher reuses or merges anything.

**The school's own records.** The calling school's students and applicants with the same name key and date of birth, or the same guardian phone and first name, are listed separately as "already in your school". They are the school's own records, so they are shown with their names (registrar permission).

**An identifier alone reveals no learner (AfroLandTech decision D16-1, Q-150; security review S16-1).** A candidate found only by a Learner ID, a previous Student ID or an external identifier is kept only when the entered date of birth or family name agrees with it. Both kinds of ID are sequential, so otherwise a registrar could step through them and read initials, birth year and school. Each dropped identifier is counted in the check's audit record, and past 10 per user per day a security alert is raised (`security.learner_identity_probe`) [IMPL-REC, config].

Every call is rate-limited per user and per school (config `alt.learner_identity`), audited in the platform log with counts and reason codes only (no names), and recorded in `identity_match_requests`. Correction and duplicate requests and external identifiers sent by a school are limited per user per hour as well (`SchoolRequestLimit`, security review S16-4) [IMPL-REC]; an external identifier already owned by another learner is refused and audited. A registration still `pending` gives the school no standing for either (S16-3).

## 6. Reuse and new IDs (`assignOrReuse`)

- **Reuse** needs (a) a candidate reference from an unexpired match request of the same school, (b) one of the verification methods `learner_id_presented`, `transfer_reference` or `verifiable_document`, (c) the registrar's explicit confirmation, and (d) for `learner_id_presented`, the typed Learner ID equal to the candidate's. The method and an evidence note are stored on the registration and in the audit log.
- **New**: otherwise a new Learner ID is created. If the match request had possible matches, each is added to `identity_review_queue` and the identity reviewers are notified (§12.6) through `IdentityReviewNotifier`. Until Prompt 18 the bound `LogIdentityReviewNotifier` records the event only (same pattern as D12-3). The platform dashboard widget counts open reviews.
- A Learner ID in status `merged` resolves to its survivor; `retired` cannot be reused.

## 7. Registration across two databases [IMPL-REC]

The central and school databases cannot share a transaction. Order:

1. **Central transaction**: create or reuse the learner, insert `learner_registrations` with status `pending`, keyed by (tenant, match request id) so a retry finds the same row and the same learner. Consume the match request.
2. **School transaction**: Student ID (or the original one for a same-school re-entry), student, identifiers, status history, guardians, custom values, previous school.
3. **Central**: `CentralRegistrationSync` brings the registration in line with the school's record (`LearnerIdentityService::reconcile()`): `pending` becomes `active` with the Student ID and admission date.

A retry with the same match request repeats nothing and must carry the same details: the match request's fields hash is checked on the retry path too (architecture review F16-2), so a retry with edited details can never hand the first learner's Learner ID to another child. A failure in step 1 or 2 leaves a `pending` registration, and trying again with the same check completes it. A failure in step 3 is caught: the school's record stands, a queued `SyncCentralRegistration` job retries (10 tries, backoff up to 30 minutes) [IMPL-REC], and a retry of the registration also completes it (code review C16-4).

**Departure and return** follow the same path (code review C16-9): after a status change that leaves or returns to the school, `reconcile()` sets `departed` with the date of the last status change, or `active` again. It is state-based: it reads the school's CURRENT record each time, so retries and late runs in any order converge. It is internal (no route or Livewire action reaches it) and touches only the resolved school's registration row. If a merge moved the registration while it was pending, the sync queues a `RelinkLearnerReference` for that student (security review S16-7). If the registrar gives up instead, the learner and its pending registration stay (the number is spent, never reused); reviewers see it only on that learner's card in the review queue. A list of stale pending registrations is follow-up P16-F11. Pending registrations are never matched as "already registered here".

**Lock order in step 1.** The match request row is locked first (it always exists, so this is a record lock that serialises retries of the same check), then the registration is read **without** a lock, then the network counter is locked. An earlier version locked the not-yet-existing registration first; that gap lock deadlocked against parallel registrations waiting on the counter (75 of 100 processes in the first run of the concurrency test). Step 1 is also retried up to three times on a deadlock: a rolled-back attempt keeps nothing and spends no number.

**Evidence.** `tests/Acceptance/Prompt16/Ac2ConcurrencyTest.php`: 100 processes register at once across 3 schools; Learner IDs are 1…100 with no duplicate or gap, and each school's Student IDs are 0001…n. The child process exits non-zero on any error and the parent checks the exact output format, so an error can never be read as an ID.

## 8. Corrections, merges and unmerges (LID-04, §10.2.2 G, D-60 row 3)

- A **school** (permission `students.edit`) files a request with a reason and an evidence note: a correction of the legal name, date of birth or sex, or a suspected duplicate. The request is stored in `identity_corrections` (status `requested`). A school never sees the other learner's details.
- A **reviewer** (`learner_identity.review`) dismisses a queue item as "not the same learner" (with a reason), or a holder of `learner_identity.manage` proposes the change. Proposing opens a `learner_identity_change` request in `ApprovalService` (the maker). A **second** holder of `learner_identity.manage` approves it (the checker). The framework refuses self-approval. **The decision, its consumption, the change and its audit records are one central transaction** (code review C16-1, the Prompt 15 C15-1 pattern): if executing fails, the approval is rolled back with it and the change stays `proposed`. The proposer is refused before the transaction opens, so the refusal audit and alert are kept. Reject is one transaction too.
- A proposed change whose approval request expires (72 hours, the framework's limit) is marked `expired` and its review item reopens; the proposer can **withdraw** it (`withdrawn`) (code review C16-2). Neither leaves the identities blocked. Two proposals for the same identities are serialised by locking the learner rows in id order and re-checking "no open change" under the lock.
- A **merge** keeps the survivor (the older Learner ID by default [IMPL-REC]; the proposer chooses). The other becomes `merged` with `merged_into`. Registrations, external identifiers and name variations are moved and recorded in an append-only `identity_merge_events` row. The merged learner's legal name becomes a variation of the survivor. Each school whose reference changed gets a tenant-aware job (`RelinkLearnerReference`) that updates `students.learner_id` and appends a `student_identifiers` history row. The job reads the registration's CURRENT owner from the registry when it runs, not the target fixed when it was queued (code review C16-8), so retries and out-of-order runs after a merge and unmerge converge. School academic records never move.
- An **unmerge** is also a two-person change. It restores everything listed in the merge event, sets the merged learner back to `active`, records an unmerge event and re-links the schools again.
- A **correction** stores the before and after values on the request and in the audit log. The old legal name is kept as a variation.

## 9. Students, guardians and lifecycle (STU-01, STU-02)

- Core fields are relational: legal names, preferred name, date of birth (required [IMPL-REC; Q-153]; must be in the past; **no age limit**), sex (optional), photo (FileStore, JPEG/PNG up to 2 MB [IMPL-REC], metadata removed with the Prompt 14 `PhotoSanitizer`, served only by a signed URL to holders of `students.view`), Learner ID and Student ID (read-only), admission year and date, status.
- Guardians: names, phone in E.164, optional second phone and email. Many-to-many links with relationship and one primary contact per student. Portal access is Prompt 29.
- **Liberian phones [IMPL-REC]:** accepted input `+231…`, `231…` or `0…`; stored as `+231` followed by 7 to 9 digits. The validator checks the country code and length only, because the numbering plan is not in the document. No operator prefix is invented.
- Statuses: Applicant, Registered, Enrolled, Promoted, Repeating, Vacation School, Graduated, Transferred Out, Transferred In, Withdrawn, Re-enrolled, Alumni. The allowed transitions are one table in `StudentLifecycle`. Every change appends to `student_status_history` with reason, date, academic year (where given) and user. **Withdrawn** needs a reason and a date. The record is then read-only: edits are refused on the server until it is re-enrolled. Nothing is deleted.
- **Re-entry:** the same Learner ID always. At the same school, the withdrawn record is re-enrolled and keeps its original Student ID. At a different school, a new Student ID is issued.
- Over-age is never a refusal: `ageOn(date)` exists for reports only.
- Prompt 16 builds the transitions to Registered, Enrolled, Withdrawn, Re-enrolled and Alumni in the screens. The page calls `StudentLifecycle::manual()`, which refuses every other status (code review C16-6). Promotion outcomes (Prompt 22), transfers (Prompt 28) and class placement (Prompt 17) call `StudentLifecycle::transition()` themselves. **Transferred In** has no caller until Prompt 28, so STU-02 is partial.

## 10. Custom fields (STU-03, §10.2.1)

- `custom_field_definitions`: scope (`student` or `applicant`), permanent key, label, help text, type (`text`, `long_text`, `number`, `date`, `select`, `multi_select`, `yes_no`, `phone`, `email`), required, position, options, validation (`max_length`, `min`, `max`), active flag.
- `custom_field_values`: typed columns (`value_text`, `value_number` DECIMAL(18,4), `value_date`, `value_bool`, `value_json`), one row per definition and owner.
- The key and type cannot change once values exist. Removing a field retires it, so its values stay readable. Managed with `config.manage` (School configuration). Values are validated on the server on every save.

## 11. Admissions (STU-04)

- `applicants` (names, date of birth, sex, guardian name and phone, the level and academic year applied for, status, offer note) and append-only `applicant_reviews` for every status change.
- Workflow: received → under review → offered → accepted, and rejected from any open status. An **accepted** applicant is registered through the same identity flow (§6), prefilled. The applicant is then linked to the student. An offer creates no registration until it is accepted (Figure 7).
- The offer letter is a plain note until the document type exists (Prompt 27). The website Admissions page is Prompt 33.
- **Activation:** Admissions is centrally activated (D-49). The Prompt 08 catalog records a dependency on Website (§29.A.3 "Depends on: Website"), while §21 lists the opposite direction. This prompt does not change the catalog. The conflict is Q-148. Consequence: Website is built in Prompt 33, so under this default no school can activate Admissions before then; the tests enable it directly (architecture review F16-9).
- An accepted application gives one student: the application row is locked and re-checked inside the school transaction, and `students.applicant_id` is unique (code review C16-5).
- **Applicant status (N16-9) [IMPL-REC]:** "Applicant" in the lifecycle list is the `applicants` record itself (Figure 7), not a status of a student row.

## 12. Authorization

| Action | Domain | Permission | Feature |
|---|---|---|---|
| View students and guardians | School | `students.view` **and** one of `academic.school_wide_scope`, `students.register`, `students.edit`, `admissions.manage` (AfroLandTech decision D16-2, Q-151: a Teacher sees no student records until class assignments exist in Prompt 17) | `students` (base) |
| Register, match, re-enroll | School | `students.register` | `students` |
| Edit, guardians, lifecycle, identity-change requests | School | `students.edit` | `students` |
| Form fields | School | `config.manage` | `school_configuration` |
| Applicants | School | `admissions.manage` | `admissions` |
| Review queue, dismiss | Platform | `learner_identity.review` | `platform.learner_identity` released |
| Propose, approve, execute changes | Platform | `learner_identity.manage` (MFA, recent confirmation on approval) | `platform.learner_identity` released |

Every check is on the server, in the action, with the school resolved (TEN-03). Ids posted back are looked up in the resolved school only.

## 13. Consequences

- The concurrency test (§33.6) runs 100 separate PHP processes registering in three schools at once.
- Merges never touch school academic data; re-linking is a reference update in each school by its own job.
- Follow-ups are listed in the decisions record.
