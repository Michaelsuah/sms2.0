# Academic years, structure, levels and curriculum; school configuration (Prompt 15)

Modules `app/Modules/AcademicCalendar` and `app/Modules/SchoolConfig`. Design and reasons: ADR 0020. Requirements ACS-01 to ACS-07 and PLT-04 (partial). Sections §9.11, §10.3.2, §18.5, §22. Session decisions D15-1 to D15-3.

## For other modules: the only way in (§9.11.6)

Use `App\Modules\AcademicCalendar\Api` and nothing else from the module. Never use its models, its tables or a fixed identifier such as `'semester_1'` or `PERIOD_1`. A static test (`tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php`) fails the build if you do.

```php
$calendar = app(AcademicCalendar::class);
$year     = $calendar->currentYearFor($levelId);              // YearRef or null
$periods  = $calendar->periods($year->id, $levelId);          // NodeRef[], the deepest depth, in order
$groups   = $calendar->nodesAtDepth($year->id, $levelId, 1);  // e.g. the semesters
$within   = $calendar->periodsWithin($groups[1]->id);         // the periods of Semester 2
$exam     = $calendar->finalExaminationFor($groups[1]->id);   // ExamRef or null; never a period
$labels   = $calendar->depthLabels($year->id, $levelId);      // ['Semester', 'Period'], the school's own words
$model    = $calendar->gradingModel($levelId);                // 'numeric' or 'descriptive'
$subjects = $calendar->curriculumSubjects($year->id, $levelId);
```

Keep `NodeRef::$id` and `ExamRef::$id` on your records. Do not assume any label, depth or count, and never store `sequence`: a correction can renumber it. A record keeps its reference inside its own year and level (P15-F12).

### Records that lock the structure (Prompts 19 and 20)

A grade, attendance or examination record that points at a period or a final examination must:

1. register its model once, in your service provider:
   `app(StructureReferences::class)->register('attendance_record', AttendanceRecord::class, 'structure_node_id', null);`
2. use the `ReferencesAcademicStructure` trait (implement `structureRecordType()` and `structureReference()`), or call `StructureLock::recordReference()` yourself inside the transaction that creates the record.

The first such record locks the structure, once, and the lock is audited. A record is refused (`StructureNotUsable`) when the year is not Active or the type is not registered. Before changing anything structural, call `StructureLock::assertEditable($structure)`; it throws `StructureLocked`.

## Lifecycle

| Thing | States and rules |
|---|---|
| Academic year | Draft → Active → Closed. One Active year per school, unless the school allows several (D15-1); a level is in at most one Active year. Activation needs a complete structure. Closing needs a reason and is final |
| Structure | One per year and level group; a level is in one structure per year. Editable until the first referencing record or until the year closes. Copying into another year makes an independent copy, without dates |
| Correction | Requested by `academic.structure_manage` (reason ≥ 10 characters) → approved or rejected by a **different** holder of `academic.structure_correction_approve` (password re-asked if old) → applied in place, version + 1 → audited with before and after. One waiting correction per structure |
| Level | From the platform list, named by the school, numeric or descriptive. Grading model fixed once the level has history. Retired, never deleted, once used |
| Curriculum version | From an effective year until the next version. Created, changed or removed only while every year it covers is open for the level (no records yet) |

## Screens (school domain)

| Path | Who | What |
|---|---|---|
| `/school/academic/levels` | `academic.structure_manage` | Levels and curriculum versions |
| `/school/academic/years` | `academic.structure_manage` | Years, adding and copying structures, the concurrent-years setting |
| `/school/academic/structures/{id}` | `academic.structure_manage` | The guided builder: 1 how the year is divided (or an example), 2 how many, 3 names and dates, 4 check and save. A locked structure opens at step 3 and sends a correction request |
| `/school/academic/corrections` | requesters and approvers | Waiting and decided corrections; approve, reject, withdraw |
| `/school/settings` | `config.manage` | Branding and logo, timezone, terminology, operating currency |
| `/school/users` | `users.manage` | Invite staff, assign and remove roles, suspend and reinstate |
| `/school/roles` | `roles.manage` | Roles, the permission catalog, custom roles (start empty) |
| `/school/audit` | `audit.view` | The school's audit log, including AfroLandTech support access |

Every action is checked again on the server (feature state, permission, own school, not suspended), whatever the screen shows.

## Provisioning

A new school gets **no** year, level or structure (Q-027). The provisioning run records that the default is empty. The setup checklist step "Academic year and structure" stays open until a structure with levels and parts is saved.

## Tests

`tests/Feature/AcademicCalendar`, `tests/Feature/SchoolConfig`, `tests/Acceptance/Prompt15` (AC1–AC4), `tests/Isolation/AcademicCalendarIsolationTest.php`, `tests/Isolation/SchoolConfigIsolationTest.php`, `tests/e2e/academic-structure.spec.ts`, and the permission matrix rows in `tests/Authorization/matrix.php`.
