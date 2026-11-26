# Prompt 03 — decisions and follow-ups (26 November 2026)

Written by Claude Code from AfroLandTech's answers in the Prompt 03 session. AfroLandTech confirms this record
when approving the Prompt 03 pull request.

## Decisions taken in the session

| ID | Question | Answer (AfroLandTech) | Effect |
|---|---|---|---|
| D3-1 | Trivy found 249 HIGH/CRITICAL findings (161 CVEs, none fixable) in the Debian bookworm app image. How should the image gate work? | **Switch to Alpine** (recommended option) | App image on `php:8.4.28-fpm-alpine` with `apk upgrade`; 0 findings; no `.trivyignore` entries. ADR 0003 #1 (implementation recommendation, not a product decision) |
| D3-2 | §16 condition: a GitHub remote must exist | **AfroLandTech provides it.** `newgenerationtech/sms2.0` was not reachable from the signed-in account (Michaelsuah), so AfroLandTech chose to create **`https://github.com/Michaelsuah/sms2.0`** (created private and empty on 26 Nov 2026; AfroLandTech made it **public** the same day, so branch protection is available on the Free plan) | CI validated on real pull requests (PR #1 green, PR #2 red as required), so no `act` deferral |

## Review findings closed in Prompt 03

Code review (`docs/reviews/prompt-03-code-review.md`): S-1 strict-types baseline frozen; S-2 coverage gate fails
on unmapped source paths; S-3 Playwright summary lists every final outcome; S-4 npm aliases and
`bundleDependencies: true`; S-5 pipefail, archive check, weekly and UID/GID image cache key passed between jobs;
S-6 `UID` exported in `scan.sh`; S-7 `icu-data-full` and a runtime test; S-8 executable bit; S-9 documentation
corrections. Nits closed: `NO_BUILD=0`, Xdebug only for Pest, "except the scanners" wording, `make deps` note.

Security review (`docs/reviews/prompt-03-security-review.md`): S-1 scanner, Playwright and base images pinned by
digest; S-2 test against inline or side-channel suppressions; S-3 no whole-file Gitleaks allowlist, plus a
Gitleaks positive control; S-4 upstream images scanned (informational) and the scope limitation recorded in the
dependency policy; S-5 weekly schedule and weekly image rebuild; S-6 required checks bound to the GitHub Actions
app, last-push approval, Actions settings documented; S-7 Playwright container read-only with the dotenv file masked.
Nits closed: daily Trivy cache key, `.cache` in `.dockerignore`, scanner split documented, branch-protection PUT
overwrite documented.

## Follow-ups (not closed here)

| ID | Source | Follow-up | Needed by |
|---|---|---|---|
| P03-F1 | Security S-4 | Make the upstream stack images (MySQL, Redis, Node, …) a blocking gate or record time-boxed exceptions; add a GitHub workflow linter (actionlint or zizmor) | 38/39 |
| P03-F2 | Security S-7 | The dev `vite` service still mounts the repository read-write (needed to write `public/build` and `node_modules`). Narrow it | 09 |
| P03-F3 | Code N-4 | Once Prompt 05 adds real isolation tests, remove the `todo` placeholder and make an empty isolation group fail CI | 05 |
| P03-F4 | Code N-5 | Extend the dynamic-connection arch rule to aliased facades, `Model::on()` and `setConnection()` | 05 |
| P03-F5 | Code N-8 | `TestStackTest` asserts the tenant test databases are empty; revisit when Prompt 05 migrates them | 05 |
| P03-F6 | Code N-7, Security N | CI retries once (`retries: 1`); flaky tests are listed as `flaky` in the summary. Decide whether a flaky result should fail CI | 41 |
| P03-F7 | Code N-10/N-11 | The pre-commit hook does not support git worktrees; the Dockerfile does not handle a host UID that collides with a system user | When needed |
| P03-F9 | GitHub setup | ~~Set fork PR approval and restrict allowed actions~~ **Closed 26 Nov 2026** (see notes) | — |
| P03-F10 | GitHub setup | Delete the remote branch `test/ac3-forbidden-jquery` (blocked for the agent by the guard) | AfroLandTech, now |
| P03-F8 | Security N | The deps cache (vendor, node_modules) is saved after the job's tests run. Caches are branch-scoped, so a PR cannot poison `main`'s; revisit if CI ever gains secrets | 43 |

## Answered in the session

| ID | Question | Answer (AfroLandTech) | Effect |
|---|---|---|---|
| Q-095 | With a single maintainer, a required approving review makes every pull request unmergeable. Which protection applies to `main`? | **Checks binding, 0 reviews** (recommended option) | PR required; all 9 CI checks required (GitHub Actions app only), branch up to date; no force-push or deletion; applies to administrators. Required reviews 0 until a second reviewer exists, then 1 with last-push approval. Deviation from Prompt 03 task 7 ("one review required"), dated 26 Nov 2026 |
| D3-3 | How does this machine get push access? | **gh CLI** (`gh auth login`, `gh auth setup-git`), run by AfroLandTech | Claude Code pushes, opens the PR and applies protection with `scripts/apply-branch-protection.sh` after a typed confirmation |
| D3-4 | Approve the review fixes, follow-ups and this record | **"Approve as recommended"** (26 Nov 2026) | Record confirmed |
| D3-5 | Apply the documented branch protection to `main` | **Apply it** (26 Nov 2026) | Applied with `scripts/apply-branch-protection.sh`; read back in `docs/evidence/PROMPT_03/ci/branch-protection.json` |
| D3-6 | Finalize Prompt 03 | **"Do as recommended and finalize the prompt 03"** (26 Nov 2026) | Actions settings applied (P03-F9), PR #1 merged to `main` after green CI |

## Notes from the GitHub setup

- Public visibility also publishes the v1.4 architecture document, `planning/` and the Claude Code configuration. The full git history was scanned by Gitleaks before the first push: no leaks.
- Repository Actions settings read on 26 Nov 2026: default workflow permissions `read` and "Actions may approve pull requests" off (both as documented). Two differ from `docs/engineering/branch-protection.md`: fork pull request approval is `first_time_contributors` (documented: all outside collaborators) and allowed actions is `all` (documented: GitHub, verified creators and the pinned ones). Not changed without AfroLandTech approval (P03-F9). **Closed 26 Nov 2026** on AfroLandTech's instruction ("do as recommended and finalize"): fork PR approval `all_external_contributors`, allowed actions `selected` (GitHub-owned and verified creators), and GitHub's own `sha_pinning_required` on. Read back in `docs/evidence/PROMPT_03/ci/actions-settings.md`.
- The throwaway AC3 branch `test/ac3-forbidden-jquery` is closed (PR #2, not merged). Its remote branch could not be deleted by Claude Code, because the Prompt 02 guard blocks remote branch deletion; AfroLandTech deletes it (P03-F10).
