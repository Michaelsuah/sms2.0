#!/usr/bin/env bash
# Evidence helper (Prompt 03 task 8; protocol step 15). Copies the summaries of the latest test and scanner runs
# from docs/evidence/latest/ (git-ignored) into docs/evidence/PROMPT_NN/test-output/ (tracked), with a manifest
# naming the commit, the date and a SHA-256 for every file. Large artefacts (HTML report, traces, screenshots,
# coverage XML) stay in latest/ and in CI artefacts; they are never committed.
#   scripts/evidence.sh 03
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

nn="${1:-}"
[[ "$nn" =~ ^[0-9]{2}$ ]] || { echo "usage: $0 NN   (two digits, e.g. 03)" >&2; exit 2; }

src=docs/evidence/latest
dest="docs/evidence/PROMPT_${nn}/test-output"
# Summaries only. Each is optional, but at least one must exist.
files=(
    pest/junit.xml
    pest/isolation-junit.xml
    coverage/summary.txt
    playwright/junit.xml
    playwright/summary.txt
    security/gitleaks.json
    security/trivy-fs.txt
    security/trivy-config.txt
    security/trivy-image.txt
    security/trivy-image-backup.txt
    security/trivy-image-tiles.txt
    security/composer-audit.txt
    security/npm-audit.txt
    security/trivy-other-images.txt
    # Prompt 11: backup/restore suite and drill, alert tests and drill, KVM 4 script tests.
    backup/results.txt
    backup/restore-pit.json
    backup/restore-latest.json
    backup/expected-drill-a.json
    backup/backup_runs.tsv
    backup/restore_drills.tsv
    backup/key-rotation-drill.txt
    monitoring/alert-tests.txt
    monitoring/alert-drill.txt
    infra/infra-tests.txt
    # Prompt 14: tile container runtime checks and resource measurements (make maps-test; development release).
    maps/tiles-tests.txt
    maps/tiles-dev-measurements.txt
)

found=()
for f in "${files[@]}"; do [ -s "$src/$f" ] && found+=("$f"); done
[ "${#found[@]}" -gt 0 ] || { echo "Nothing to copy: $src has no test output. Run make test, make e2e or make scan first." >&2; exit 1; }

rm -rf "$dest"
mkdir -p "$dest"
{
    echo "# Test output copied by scripts/evidence.sh"
    echo "Commit: $(git rev-parse HEAD)$(git diff --quiet HEAD -- . ':!docs/evidence' || echo ' (with uncommitted changes)')"
    echo "Copied: $(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo
    echo "| File | Modified (UTC) | SHA-256 |"
    echo "|---|---|---|"
} > "$dest/MANIFEST.md"

for f in "${found[@]}"; do
    mkdir -p "$dest/$(dirname "$f")"
    cp "$src/$f" "$dest/$f"
    echo "| $f | $(date -u -r "$src/$f" +%Y-%m-%dT%H:%M:%SZ) | $(sha256sum "$src/$f" | cut -d' ' -f1) |" >> "$dest/MANIFEST.md"
done

missing=()
for f in "${files[@]}"; do [ -s "$src/$f" ] || missing+=("$f"); done
if [ "${#missing[@]}" -gt 0 ]; then
    { echo; echo "Not present in this copy (not run, or no output): ${missing[*]}"; } >> "$dest/MANIFEST.md"
fi

echo "Copied ${#found[@]} file(s) to $dest"
