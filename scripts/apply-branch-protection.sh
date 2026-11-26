#!/usr/bin/env bash
# Applies the branch protection in docs/engineering/branch-protection.md to main with the gh CLI (Prompt 03 task 7).
# Run only with AfroLandTech approval:   scripts/apply-branch-protection.sh OWNER/REPO
# It prints the request and asks for confirmation before sending anything. Note: the PUT replaces the whole
# protection of main, so settings made by hand that are not in this request are removed.
# app_id 15368 is GitHub Actions: only statuses posted by the Actions app satisfy a required check (security S-6).
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

repo="${1:-}"
[[ "$repo" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || { echo "usage: $0 OWNER/REPO" >&2; exit 2; }
command -v gh >/dev/null || { echo "gh is not installed. Use option A in docs/engineering/branch-protection.md." >&2; exit 1; }
command -v jq >/dev/null || { echo "jq is required." >&2; exit 1; }

checks="$(sed -n '/<!-- required-checks:start -->/,/<!-- required-checks:end -->/p' docs/engineering/branch-protection.md \
    | sed -n 's/^| `\([^`]*\)` |.*/\1/p' | jq -R . | jq -s 'map({context: ., app_id: 15368})')"
[ "$(jq length <<<"$checks")" -gt 0 ] || { echo "No required checks found in the document." >&2; exit 1; }

body="$(jq -n --argjson checks "$checks" '{
    required_status_checks: {strict: true, checks: $checks},
    enforce_admins: true,
    # Q-095 (26 Nov 2026): 0 required reviews while there is one maintainer; raise to 1 with
    # require_last_push_approval when a second reviewer exists (docs/engineering/branch-protection.md).
    required_pull_request_reviews: {required_approving_review_count: 0, dismiss_stale_reviews: true},
    restrictions: null,
    required_conversation_resolution: true,
    allow_force_pushes: false,
    allow_deletions: false
}')"

echo "PUT repos/$repo/branches/main/protection"
echo "$body"
read -r -p "Apply this protection to $repo main? Type yes: " answer
[ "$answer" = yes ] || { echo "Cancelled."; exit 1; }
gh api --method PUT "repos/$repo/branches/main/protection" --input - <<<"$body"
echo "Applied. Verify with: gh api repos/$repo/branches/main/protection"
