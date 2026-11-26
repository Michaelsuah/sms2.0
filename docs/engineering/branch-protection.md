# Branch protection for `main`

Prompt 03 task 7 (AC5). Requirements: SEC-07, OPS-02 (§18.5, §27 "Ongoing / Cross-Phase").

## Rules

| Setting | Value |
|---|---|
| Branch | `main` |
| Require a pull request before merging | Yes |
| Required approving reviews | **0 for now** (Q-095, AfroLandTech decision of 26 Nov 2026: one maintainer, so a required review would block every merge). Target once a second reviewer exists: **1**, dismiss stale approvals, last push approved by someone other than its author |
| Require status checks to pass | Yes, and require branches to be up to date before merging (strict) |
| Required checks | The CI job names listed below, each bound to the **GitHub Actions** app (app id 15368), so a status posted by anything else with the same name does not count |
| Require conversation resolution | Yes |
| Allow force pushes | **No** |
| Allow deletions | **No** |
| Apply to administrators | **Yes**: the CI checks bind the maintainer too. No bypass |

### Required checks

These are the `name:` values of the jobs in `.github/workflows/ci.yml`. A test
(`tests/Unit/Engineering/QualityGateConfigurationTest.php`) fails if a name listed here is not a job in the
workflow, so this list and the workflow cannot drift apart.

<!-- required-checks:start -->
| Check | What it enforces |
|---|---|
| `Build app image` | The `sms20-app` image builds (used by every other job) |
| `Lint (Pint)` | `make lint`: Laravel preset code style |
| `Static analysis (PHPStan)` | `make stan`: Larastan level 5 |
| `Tests (Pest)` | `make pest` (unit, feature, arch and acceptance groups, parallel, coverage gate), then `make isolation` as a separate step |
| `Claude Code hook tests` | `make test-hooks`: the Prompt 02 guard hooks and their self-test |
| `Frontend build and dependency policy` | Production asset build, then `make deps-policy` (D-06 forbidden packages) |
| `E2E (Playwright + axe)` | `make e2e`: desktop and throttled 360×640 mobile, no serious or critical axe violation |
| `Security scanners` | Gitleaks (full history), Trivy fs/config/image at HIGH and CRITICAL, `composer audit`, `npm audit --omit=dev --audit-level=high` |
| `Docs integrity` | `make docs-integrity`: the v1.4 architecture document checksum |
<!-- required-checks:end -->

## Repository Actions settings

Set these under **Settings → Actions → General**:

| Setting | Value | Why |
|---|---|---|
| Workflow permissions | **Read repository contents** (the default `GITHUB_TOKEN` is read-only) | The workflow also declares `permissions: contents: read` |
| Allow GitHub Actions to create and approve pull requests | **Off** | A workflow must never approve its own change |
| Fork pull request workflows | **Require approval for all external contributors** | Fork code runs only after a maintainer looks at it. CI never uses `pull_request_target` |
| Actions permissions | Allow actions by GitHub and verified creators, and **require actions to be pinned to a full-length commit SHA** | Supply chain (§18.5) |

## Applying the rules

Branch protection is a repository setting that only an owner can change, and changing it affects everyone, so it
is applied only with AfroLandTech's approval.

### Option A: GitHub web interface

1. Open the repository on GitHub, then **Settings → Branches → Add branch ruleset** (or **Add classic branch
   protection rule**) for `main`.
2. Turn on every setting in the table above.
3. Under required status checks, add each check name from the list. A check can be selected only after it has run
   once, so open a pull request first and let CI finish.
4. Save. Then open a test pull request and confirm that the merge button stays blocked until every check is green
   and one review is approved.

### Option B: `gh` CLI

After `gh auth login` with an account that administers the repository, run `scripts/apply-branch-protection.sh
OWNER/REPO`. The script reads the check names from this file, shows the request, and asks before sending it.
The request replaces the whole protection of `main`, so re-run it after any change to this document instead of
editing protection by hand.

## Deployment

The workflow has no deployment job (checked by the same test). Prompt 43 adds deployment behind a protected
`production` environment with required manual approval and an AfroLandTech authorization record in
`docs/decisions/deployments/` (CLAUDE.md non-negotiable 8).
