# Privacy note: learner identity and student records (Prompt 16)

Most learners are minors. This note says what the system keeps about them, where, who sees it, and what it never does. Sections §9.2.1, §10.2.2 A–G, §18.2, §18.5; ADR 0021. It describes the software as built. It is not legal advice: the legal basis, consent wording and retention periods are AfroLandTech's to confirm (legal retention periods for minors' data are external dependency EV-01; until answered, nothing is deleted).

## What is kept where

| Where | What | Never |
|---|---|---|
| **Central Learner Identity Registry** (AfroLandTech central database) | Learner ID; legal name and known name variations; date of birth; sex (optional); status (active, merged, retired); for each school attended: the school, its Student ID, admission and departure dates; external identifiers the school chose to record, with how they were checked | Grades, attendance, finance, health, welfare, discipline, guardians, phone numbers, addresses, photos, school-defined fields. A test fails the build if a central identity table gains a column with such a name (`Ac5PrivacySecurityTest`) |
| **The school's own database** | The student record, guardians and their phone numbers, photo, school-defined fields, previous schools, status history, applications | Another school's learners |
| **File storage** (not MySQL) | The photo, with its EXIF/XMP metadata (device, GPS) removed before storage | — |

## Who sees what

- **A school** sees its own students only. It cannot browse or search the network.
- **An identity check** answers "no likely match" or a short list showing only **first and family initials, birth year and the most recent school's name**. Never the full name, the date of birth, the Learner ID, the Student ID, a guardian or any school field of another school. A test proves this for school B checking school A's learner (`StudentsIsolationTest`).
- **Reuse of a Learner ID** needs positive verification: the family presents the Learner ID, a transfer reference, or a document the registrar can verify, and the registrar confirms. Similar details are never enough. How it was verified is recorded.
- **AfroLandTech Learner Identity Reviewers** (platform role, §16.1.1) see the full central identity of records in the review queue, to decide whether two records are the same person. They never see school records.
- **Governance users** (Ministry, County, District) have no access to the identity registry or the review screens (route matrix).

## Safeguards

- **Rate limits** on identity checks: per registrar per minute and per school per hour (`config/alt.php` `learner_identity`). Requests to AfroLandTech and external identifiers are limited per user per hour. A refusal is audited with the user.
- **No lookup by identifier alone:** a typed Learner ID, previous Student ID or external identifier shows a learner only when the date of birth or family name also agrees (interim, Q-150). Identifiers that matched someone else are counted, and repeated attempts raise a security alert.
- **Least privilege in the school:** until class assignments exist (Prompt 17), only staff with school-wide scope see student records, guardian contacts and photos; a Teacher sees none (interim, Q-151).
- **Platform reads are audited:** each opening of the identity review page records which identities were shown (ids only).
- **Audit** of every check (counts and reasons only, never the searched name or date of birth), every registration, reuse, request, proposal, approval, merge and unmerge.
- **Notices** to reviewers carry record ids only.
- **Maker-checker** for every merge, correction and unmerge: the person who proposes can never approve (D-60).
- **No automatic merge**, ever. Possible duplicates go to a review queue.
- **Photos**: JPG or PNG only, checked by content, at most 2 MB and 4,000 × 4,000 pixels, metadata removed, shown through a signed link valid 5 minutes to holders of `students.view` in the same school.
- **Guardian phone numbers stay in the school.** They are matched only against the school's own records (Q-149).
- **Nothing is deleted** by staff: a learner who leaves becomes read-only. Retention and deletion follow the retention classes (Prompt 13) and the tenant lifecycle.

## Open points for AfroLandTech

- Q-149: whether guardian phones should ever help matching across schools (today: no).
- Q-150: when a typed identifier counts as a match. Q-151: who sees student records and guardian contacts before class assignments. Q-154: what happens to central identity data when a learner leaves the network or a school is deleted (today: nothing central is deleted; match-request purge is P16-F14).
- National learner identifiers (EV-07, "existence of national learner identifiers"): until AfroLandTech confirms, identifiers are recorded manually, optional and never required.
- Retention of central identity records after a learner leaves the network: not defined in v1.4; nothing is deleted until AfroLandTech decides.
