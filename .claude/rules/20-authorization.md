---
paths:
  - "app/**/*.php"
  - "routes/**/*.php"
  - "resources/views/**/*.blade.php"
---
# Authorization (§8.7.3, §16)
- Authorize on the server for every request and every Livewire action. Hiding a menu, button or field is never the control.
- Every check combines: feature released + school entitled + activation state (Active/Read-only) + role permission + assignment or geographic scope.
- Four domains (Platform, Governance, School, Public) have separate route groups, guards, menus and policies. Governance roles must get 403 on every platform route.
- Grade sheets need permission **and** an active class-subject or sponsor assignment.
- MFA is mandatory and server-enforced for the D-61 roles.
- Sensitive operations listed in D-60 are maker-checker: the preparer can never be the approver.
