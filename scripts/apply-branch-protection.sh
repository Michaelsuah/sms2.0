#!/usr/bin/env bash
# Applies the branch protection in docs/engineering/branch-protection.md to main with the gh CLI (Prompt 03 task 7).
# Run only with AfroLandTech approval:   scripts/apply-branch-protection.sh OWNER/REPO
# It prints the request and asks for confirmation before sending anything.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

repo="${1:-}"
[[ "$repo" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || { echo "usage: $0 OWNER/REPO" >&2; exit 2; }
command -v gh >/dev/null || { echo "gh is not installed. Use option A in docs/engineering/branch-protection.md." >&2; exit 1; }
command -v jq >/dev/null || { echo "jq is required." >&2; exit 1; }

checks="$(sed -n '/<!-- required-checks:start -->/,/<!-- required-checks:end -->/p' docs/engineering/branch-protection.md \
    | sed -n 's/^| `\([^`]*\)` |.*/\1/p' | jq -R . | jq -s 'map({context: .})')"
[ "$(jq length <<<"$checks")" -gt 0 ] || { echo "No required checks found in the document." >&2; exit 1; }

body="$(jq -n --argjson checks "$checks" '{
    required_status_checks: {strict: true, checks: $checks},
    enforce_admins: true,
    required_pull_request_reviews: {required_approving_review_count: 1, dismiss_stale_reviews: true},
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
