<?php

declare(strict_types=1);

/*
| Prompt 07 permission matrix (task 10, AC6, §16.3, §33.6 "authorization tests per domain"): every route of the
| application × every role → the HTTP status expected for a fully signed-in identity holding exactly that role.
|
| Roles are every baseline template of every domain (tests/Authorization/Support/MatrixRunner::roles(), currently
| 31) plus "guest": 32 roles × 61 routes = 1,952 cells at the end of Prompt 07. Statuses are looked up most specific first: "<bucket>:<role key>", then "<bucket>", then "*".
| Buckets are the guard a role signs in with: platform, governance, school (staff), student, parent.
| Prompt 10: registry and governance-assignment routes (see the entries).
| Prompt 08: feature-management routes. No platform template holds features.activate or plans.manage (granted
| individually, §16.1), so every platform role gets 403; the school page needs features.request (School Administrator and
| Principal templates). The real feature catalog is seeded for every cell (Feature Management is released: pilot).
|
| The rules the entries follow:
|   - A session of ANOTHER domain gets 403 on every route of a domain, sign-in pages included (§16.3, D-03).
|   - Guests and sessions of another guard of the same domain see sign-in/password pages (200) and are sent to
|     sign-in (302) from everything else.
|   - The identity's own pages answer 200; mfa.challenge without a confirmed factor redirects to enrolment (302);
|     sign-out and "sign out other sessions" redirect (302).
|   - identity.administer needs the identity.administer permission: 403 without it; with it the request passes
|     authorization and the (non-existent) account is not found (404).
|   - switch-domain is refused (403) for every template: none has a verified governance link.
|   - Framework routes (Livewire, health, signed file links) answer the same for everyone ("*").
|
| tests/Authorization/PermissionMatrixTest.php fails when a route is missing here, when an entry names a route that no
| longer exists, or when any cell differs. Every later prompt adds its routes to this file.
*/

return [
    'GET /' => ['*' => 200],
    'GET livewire-*/css/{component}.css' => ['*' => 404],
    'GET livewire-*/css/{component}.global.css' => ['*' => 404],
    'GET livewire-*/js/{component}.js' => ['*' => 404],
    'GET livewire-*/livewire.csp.min.js.map' => ['*' => 200],
    'GET livewire-*/livewire.js' => ['*' => 200],
    'GET livewire-*/livewire.min.js.map' => ['*' => 200],
    'GET up' => ['*' => 200],
    'default-livewire.update' => ['*' => 404],
    'files.download' => ['*' => 403],
    // Prompt 09 component gallery: registered in local and testing only (fictional data, no sign-in); absent elsewhere.
    'dev.components' => ['*' => 200],
    'governance.confirm' => ['guest' => 302, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.home' => ['guest' => 302, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.identity.administer' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.login' => ['guest' => 200, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.logout' => ['guest' => 302, 'platform' => 403, 'governance' => 302, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.mfa.challenge' => ['guest' => 302, 'platform' => 403, 'governance' => 302, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.mfa.enrol' => ['guest' => 302, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.password.request' => ['guest' => 200, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.password.reset' => ['guest' => 200, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.sessions' => ['guest' => 302, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.sessions.others' => ['guest' => 302, 'platform' => 403, 'governance' => 302, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.switch-domain' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'livewire.preview-file' => ['*' => 401],
    'livewire.upload-file' => ['*' => 401],
    'parent.confirm' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 200],
    'parent.home' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 200],
    'parent.logout' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'parent.mfa.challenge' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'parent.mfa.enrol' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 200],
    'parent.sessions' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 200],
    'parent.sessions.others' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'platform.confirm' => ['guest' => 302, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.features.bulk' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.features.catalog' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.features.history' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.features.plans' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.features.school' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.features.schools' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    // Prompt 10: registry routes need registry.manage, which no platform template holds (granted individually, §16.1);
    // the assignment screen needs governance.users_manage, held by the Platform Super Administrator template.
    'platform.governance.assignments' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:platform_super_administrator' => 200],
    'platform.registry.counties' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.registry.county' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.registry.districts' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.registry.district' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.registry.history' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.registry.school' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.registry.schools' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.home' => ['guest' => 302, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.identity.administer' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:platform_super_administrator' => 404],
    'platform.login' => ['guest' => 200, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.logout' => ['guest' => 302, 'platform' => 302, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.mfa.challenge' => ['guest' => 302, 'platform' => 302, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.mfa.enrol' => ['guest' => 302, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.password.request' => ['guest' => 200, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.password.reset' => ['guest' => 200, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.sessions' => ['guest' => 302, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.sessions.others' => ['guest' => 302, 'platform' => 302, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'school.confirm' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 302, 'parent' => 302],
    'school.features' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'school:principal' => 200, 'student' => 302, 'parent' => 302],
    'school.home' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 302, 'parent' => 302],
    'school.identity.administer' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404],
    'school.login' => ['guest' => 200, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 200, 'parent' => 200],
    'school.logout' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'school.mfa.challenge' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'school.mfa.enrol' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 302, 'parent' => 302],
    'school.password.request' => ['guest' => 200, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 200, 'parent' => 200],
    'school.password.reset' => ['guest' => 200, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 200, 'parent' => 200],
    'school.sessions' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 302, 'parent' => 302],
    'school.sessions.others' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'school.switch-domain' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302],
    'student.confirm' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 200, 'parent' => 302],
    'student.home' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 200, 'parent' => 302],
    'student.logout' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'student.mfa.challenge' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'student.mfa.enrol' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 200, 'parent' => 302],
    'student.sessions' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 200, 'parent' => 302],
    'student.sessions.others' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    // Prompt 12: onboarding, platform console, support access, activation links and the school's profile and support log.
    // No platform template holds the onboarding, provisioning or support permissions (granted individually, §16.1); the
    // Platform Super Administrator holds audit.view and admins.manage (platform audit and configuration pages).
    'governance.activate' => ['guest' => 200, 'platform' => 403, 'governance' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.activate' => ['guest' => 200, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'school.activate' => ['guest' => 200, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 200, 'parent' => 200],
    'platform.onboarding.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.onboarding.create' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.onboarding.show' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.onboarding.edit' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.onboarding.photo' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.schools' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.school' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.lists' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.change-requests' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.monitoring' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.audit' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:platform_super_administrator' => 200],
    'platform.console.config' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:platform_super_administrator' => 200],
    'platform.support.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.support.view' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'school.profile' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'school:principal' => 200, 'student' => 302, 'parent' => 302],
    'school.support-log' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'school:principal' => 200, 'student' => 302, 'parent' => 302],
    // Prompt 13: lifecycle, deletion approval, tenant export and the school's offboarding page. No platform template holds
    // tenant.lifecycle, tenant.approve_deletion or tenant.export (granted individually, §16.1); the lifecycle and
    // deletion screens also open for a Platform Super Administrator (D-21, D-23 approver), whose lookup of an unknown
    // school or request then answers 404. The school page opens for any holder of its view permissions.
    'platform.console.school.lifecycle' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:platform_super_administrator' => 404],
    'platform.console.school.exports' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.deletions' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:platform_super_administrator' => 200],
    'platform.console.deletion' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:platform_super_administrator' => 404],
    'platform.exports.download' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'school.offboarding' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'school:principal' => 200, 'school:bursar' => 200, 'student' => 302, 'parent' => 302],
    'school.offboarding.export' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302],
    // Prompt 14: School Network Map. No platform template holds map.view, location.verify or onboarding.manage (granted
    // individually, §16.1). The governance map opens for the templates holding governance map.view; the school's
    // location page for the templates holding location.propose_correction. The API answers 401 (JSON) instead of a
    // redirect. The two POST APIs are idempotent: the matrix sends no Idempotency-Key, so a session of the right domain
    // gets 400 before the action runs; the action's own permission check (403) is covered in tests/Feature/Mapping.
    'platform.map.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.map.verifications' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.map.location.photo' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.map.releases' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.console.school.location' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'api.platform.schools.geo' => ['guest' => 401, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'api.platform.schools.locations' => ['guest' => 401, 'platform' => 400, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'governance.map' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'governance:ministry_administrator' => 200, 'governance:county_education_officer' => 200, 'governance:district_education_officer' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'api.governance.schools.geo' => ['guest' => 401, 'platform' => 403, 'governance' => 403, 'governance:ministry_administrator' => 200, 'governance:county_education_officer' => 200, 'governance:district_education_officer' => 200, 'school' => 403, 'student' => 403, 'parent' => 403],
    'school.location' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'school:principal' => 200, 'student' => 302, 'parent' => 302],
    // Prompt 15: academic set-up (academic.structure_manage: School Administrator template) and structure corrections
    // (structure_manage OR structure_correction_approve: School Administrator and Principal). The structure page gets a
    // well-formed id that matches no record: 404 once authorized. School configuration: config.manage, users.manage and
    // roles.manage are School Administrator only; audit.view is School Administrator and Principal.
    'school.academic.levels' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'student' => 302, 'parent' => 302],
    'school.academic.years' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'student' => 302, 'parent' => 302],
    'school.academic.structure' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 404, 'student' => 302, 'parent' => 302],
    'school.academic.corrections' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'school:principal' => 200, 'student' => 302, 'parent' => 302],
    'school.settings' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'student' => 302, 'parent' => 302],
    'school.users' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'student' => 302, 'parent' => 302],
    'school.roles' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'student' => 302, 'parent' => 302],
    'school.audit' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'school:school_administrator' => 200, 'school:principal' => 200, 'student' => 302, 'parent' => 302],
    'api.school.location-corrections' => ['guest' => 401, 'platform' => 403, 'governance' => 403, 'school' => 400, 'student' => 401, 'parent' => 401],
    // Prompt 16: students (students.view), registration (students.register), the student page (a well-formed id that
    // matches no record: 404 once authorized), form fields (config.manage), admissions (admissions.manage + the
    // centrally activated Admissions feature, not activated in the matrix: 404 "not available" per FeatureUnavailable), and the platform identity review page
    // (learner_identity.review).
    'school.students.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200, 'school:principal' => 200, 'school:vice_principal_academics' => 200, 'school:registrar' => 200],
    'school.students.show' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404, 'school:principal' => 404, 'school:vice_principal_academics' => 404, 'school:registrar' => 404],
    'school.students.register' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200, 'school:registrar' => 200],
    'school.students.register_applicant' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404, 'school:registrar' => 404],
    'school.students.fields' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200],
    // Prompt 17 (§10.2, §10.3, §10.3.1, §10.10): school records. D17-1: a Teacher sees only the learners of classes they
    // teach or sponsor; the matrix Teacher holds no assignment, so the student pages stay 403 for them (code review C17-5;
    // an assigned teacher's 200 is proven in tests/Feature/SchoolRecords/StudentVisibilityTest.php). The base features are
    // always active (D-49), so a holder of the page permission gets 200, and 404 for a staff record that does not exist.
    'school.staff.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200, 'school:principal' => 200, 'school:hr_officer' => 200],
    'school.staff.show' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404, 'school:principal' => 404, 'school:hr_officer' => 404],
    'school.classes.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200],
    'school.subjects.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200],
    'school.class_subjects.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200],
    'school.sponsors.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200],
    'school.enrollment.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200, 'school:registrar' => 200],
    'school.timetable.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200, 'school:principal' => 200, 'school:vice_principal_academics' => 200, 'school:teacher' => 200],
    'school.admissions.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404, 'school:registrar' => 404],
    'platform.learner_identity.index' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403, 'platform:learner_identity_reviewer' => 200],
    // Prompt 18 (§12, §12.5): Notification Engine and SMS credits. Only the School Administrator template holds the
    // school SMS permissions; SMS (sms) is centrally activated and not activated in the matrix, so its pages answer 404
    // ("not available") to that role. Notification settings belong to School Configuration (always active): 200. The
    // inbox is every signed-in staff account's own notices. Push subscription POST without a body is refused by
    // validation (302 back); DELETE without an endpoint changes nothing (204). No platform template holds sms.view
    // (granted individually, §16.1). The delivery-report webhook takes a provider key of 2–20 letters; the matrix sample
    // "x" matches no route (404); its signature check is covered in tests/Feature/Notifications.
    'school.sms.send' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404],
    'school.sms.history' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404],
    'school.sms.credits' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 404],
    'school.notifications.settings' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 302, 'parent' => 302, 'school:school_administrator' => 200],
    'school.notifications' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 200, 'student' => 302, 'parent' => 302],
    'school.push.subscribe' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 302, 'student' => 302, 'parent' => 302],
    'school.push.unsubscribe' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 204, 'student' => 302, 'parent' => 302],
    'platform.sms' => ['guest' => 302, 'platform' => 403, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'platform.notifications' => ['guest' => 302, 'platform' => 200, 'governance' => 403, 'school' => 403, 'student' => 403, 'parent' => 403],
    'integrations.sms.reports' => ['*' => 404],
];
