# Prompt 04 — CI on PR #3

- PR: https://github.com/Michaelsuah/sms2.0/pull/3 (`prompt/04-application-foundation` → `main`)
- Commit checked: b172a25
- Run: https://github.com/Michaelsuah/sms2.0/actions/runs/45956834111 — read back with `gh pr checks 3` on 27 Nov 2026

| Job | Result | Duration |
|---|---|---|
| Build app image | pass | 1m58s |
| Claude Code hook tests | pass | 25s |
| Docs integrity | pass | 25s |
| Frontend build and dependency policy | pass | 36s |
| Lint (Pint) | pass | 30s |
| Static analysis (PHPStan) | pass | 29s |
| Tests (Pest) | pass | 1m2s |
| E2E (Playwright + axe) | pass | 1m41s |
| Security scanners | pass | 54s |

All 9 required checks green. The finalisation commit (register and report status only) runs CI again before merge.
