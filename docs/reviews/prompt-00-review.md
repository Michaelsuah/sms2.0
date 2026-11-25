# Prompt 00 — independent code review (code-reviewer agent)

Summary of the agent's two reports, recorded by the author session.

| Round | Verdict | Findings |
|---|---|---|
| 1 | CHANGES REQUIRED | 3 blocking, 8 should-fix, 10 nits |
| 2 (staged fixes) | APPROVE | 0 blocking, 1 should-fix, 4 nits |

| ID | Finding | Result |
|---|---|---|
| B1 | `verify` AC4 check passed with Alpine installed | Fixed; planted package now fails the check |
| B2 | Clean clone had no built assets, so `make test` failed | Fixed; `clean-clone.txt` |
| B3 | `fresh-dev` guard could be bypassed with `DB_URL` | Fixed; guard refuses it (probed by author and reviewer) |
| S1–S4 | `verify` checks that could pass falsely (database denial, queue worker, port binding, secret masking) | Fixed |
| S5 | phpMyAdmin and Playwright not non-root | Fixed; phpMyAdmin proven (uid 33, HTTP 200). Playwright's browser run is proven in Prompt 03 |
| S6 | `APP_DEBUG=true` in `.env.example` | Fixed |
| S7 | `npm ci` under a running Vite server | Mostly fixed: runs only when the lockfile changed |
| S8 | Overstated isolation; cached config could aim tests at `alt_central` | Fixed; `TestCase` aborts, wording corrected |
| R2 should-fix | `prod` image claim unproven | Proven; `prod-image-build.txt` |
| R2 nits | Secret check wording and multi-line case, log pattern, ADR placement | Fixed after approval; not re-reviewed |

Accepted and unchanged: two `make test` runs at the same time stop each other's containers.
