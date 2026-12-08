#!/usr/bin/env bash
# Security scanners (Prompt 03 task 4; SEC-02, SEC-07, §18.5). Every scanner runs in a pinned container.
#   scripts/scan.sh gitleaks   secrets in the whole git history (offline; also part of make test)
#   scripts/scan.sh trivy      Trivy fs (lockfiles), config (Dockerfiles) and images sms20-app, -backup and -tiles (:dev), HIGH and CRITICAL
#   scripts/scan.sh audit      composer audit and npm audit --omit=dev --audit-level=high
#   scripts/scan.sh all        all of the above (make scan)
#   scripts/scan.sh images     informational only: the third-party images of the stack (never fails; see below)
# Exit status 0 only when every selected scanner is clean. Exceptions: .trivyignore only, each with a reason and
# an expiry date (exp:YYYY-MM-DD). Reports go to docs/evidence/latest/security/.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
# shellcheck source=scripts/scanner-versions.env
source scripts/scanner-versions.env

OUT=docs/evidence/latest/security
mkdir -p "$OUT" .cache/trivy
USER_ID="$(id -u):$(id -g)"
# Compose files use ${UID}/${GID}; export both so containers started from here match the caller (code review S-6).
export UID
export GID="${GID:-$(id -g)}"
DEV=(docker compose -f compose.yaml -f compose.dev.yaml)

run_gitleaks() {
    echo "== Gitleaks positive control (a synthetic token must be detected)"
    # The token is assembled here so that no file in the repository contains one. A scanner that finds nothing
    # here is broken, so the scan cannot pass vacuously (security review S-3).
    local probe
    probe="$(mktemp -d)"
    printf 'token = "%s%s"\n' "ghp_" "$(printf 'aB3dE6gH9jK2mN5pQ8sT1vW4yZ7bC0eF3hJ6' | head -c 36)" > "$probe/probe.txt"
    if docker run --rm --user "$USER_ID" -e HOME=/tmp -v "$probe:/probe:ro" "$GITLEAKS_IMAGE" \
        dir /probe --no-banner --redact --exit-code 1 >/dev/null 2>&1; then
        rm -rf "$probe"
        echo "Gitleaks did not detect the synthetic token: the scanner or its rules are broken."
        return 1
    fi
    rm -rf "$probe"
    echo "detected, as expected"
    echo "== Gitleaks (git history)"
    docker run --rm --user "$USER_ID" -e HOME=/tmp -v "$PWD:/repo:ro" -v "$PWD/$OUT:/out" "$GITLEAKS_IMAGE" \
        git /repo --config /repo/.gitleaks.toml --redact --no-banner --exit-code 1 \
        --report-format json --report-path /out/gitleaks.json
}

trivy() {
    docker run --rm --user "$USER_ID" -e HOME=/tmp -v "$PWD:/src:ro" -v "$PWD/.cache/trivy:/cache" -v "$PWD/$OUT:/out" \
        "$TRIVY_IMAGE" --cache-dir /cache "$@"
}

# Never scanned: installed packages (the lockfiles are), local secrets, generated files, scratch copies.
SKIP_DIRS=/src/vendor,/src/node_modules,/src/docker/secrets,/src/storage,/src/.cache,/src/.git,/src/public/build,/src/planning/tool-assessment
# --quiet, not --no-progress: `trivy config` does not accept --no-progress.
COMMON=(--severity HIGH,CRITICAL --exit-code 1 --ignorefile /src/.trivyignore --quiet)

run_trivy() {
    local status=0
    echo "== Trivy fs (composer.lock, package-lock.json, dev dependencies included)"
    trivy fs "${COMMON[@]}" --scanners vuln --include-dev-deps --skip-dirs "$SKIP_DIRS" --format table --output /out/trivy-fs.txt /src || status=1
    cat "$OUT/trivy-fs.txt"
    echo "== Trivy config (Dockerfiles and other configuration)"
    trivy config "${COMMON[@]}" --skip-dirs "$SKIP_DIRS" --format table --output /out/trivy-config.txt /src || status=1
    cat "$OUT/trivy-config.txt"
    echo "== Trivy image sms20-app:dev"
    docker image inspect sms20-app:dev >/dev/null 2>&1 || { echo "sms20-app:dev is not built. Run: make build"; return 1; }
    # docker save + --input: the scanner never gets the Docker socket.
    docker save sms20-app:dev -o .cache/sms20-app.tar
    trivy image "${COMMON[@]}" --scanners vuln --input /src/.cache/sms20-app.tar --format table --output /out/trivy-image.txt || status=1
    rm -f .cache/sms20-app.tar
    cat "$OUT/trivy-image.txt"
    # Prompt 11: the backup agent image is first-party too (ADR 0014), so it is part of the gate.
    echo "== Trivy image sms20-backup:dev"
    docker image inspect sms20-backup:dev >/dev/null 2>&1 \
        || docker compose -f compose.yaml -f compose.test.yaml build -q backup >/dev/null || { echo "sms20-backup:dev could not be built"; return 1; }
    docker save sms20-backup:dev -o .cache/sms20-backup.tar
    trivy image "${COMMON[@]}" --scanners vuln --input /src/.cache/sms20-backup.tar --format table --output /out/trivy-image-backup.txt || status=1
    rm -f .cache/sms20-backup.tar
    cat "$OUT/trivy-image-backup.txt"
    # Prompt 14 (D14-5): the tile server image is built from the pinned upstream image and is part of the gate (AC2).
    echo "== Trivy image sms20-tiles:dev"
    docker image inspect sms20-tiles:dev >/dev/null 2>&1 \
        || docker compose -f compose.yaml -f compose.test.yaml --profile maps build -q tiles >/dev/null || { echo "sms20-tiles:dev could not be built"; return 1; }
    docker save sms20-tiles:dev -o .cache/sms20-tiles.tar
    trivy image "${COMMON[@]}" --scanners vuln --input /src/.cache/sms20-tiles.tar --format table --output /out/trivy-image-tiles.txt || status=1
    rm -f .cache/sms20-tiles.tar
    cat "$OUT/trivy-image-tiles.txt"
    return "$status"
}

run_audit() {
    local status=0
    echo "== composer audit"
    "${DEV[@]}" run --rm --no-deps -T app composer audit --locked --no-interaction 2>&1 | tee "$OUT/composer-audit.txt" || status=1
    echo "== npm audit --omit=dev --audit-level=high"
    "${DEV[@]}" run --rm --no-deps -T vite npm audit --omit=dev --audit-level=high 2>&1 | tee "$OUT/npm-audit.txt" || status=1
    return "$status"
}

# Third-party images of the stack (security review S-4). Informational, NOT a gate: these are upstream images
# already at their newest patch tags, so their findings are fixed only by upstream rebuilds. The scope limitation
# is recorded in docs/engineering/dependency-policy.md; making them a gate is a Prompt 38/39 decision.
run_images() {
    local image
    echo "== Trivy, other stack images (informational, does not fail)"
    : > "$OUT/trivy-other-images.txt"
    for image in $(sed -n 's/^ *image: *"\{0,1\}\([^" ]*\)"\{0,1\}$/\1/p' compose.yaml compose.dev.yaml compose.test.yaml | grep -v '^sms20-app' | sort -u); do
        local counts
        counts="$(trivy image --severity HIGH,CRITICAL --scanners vuln --quiet --timeout 20m --format json "$image" 2>/dev/null \
            | jq -r '[.Results[]?.Vulnerabilities[]?] as $v | "\($v | map(select(.Severity == "HIGH")) | length) HIGH, \($v | map(select(.Severity == "CRITICAL")) | length) CRITICAL, \($v | map(select(.FixedVersion // "" | length > 0)) | length) with a fix upstream"' \
            || echo "scan failed")"
        echo "$image: $counts" | tee -a "$OUT/trivy-other-images.txt"
    done
    return 0
}

status=0
case "${1:-all}" in
    gitleaks) run_gitleaks || status=1 ;;
    trivy) run_trivy || status=1 ;;
    audit) run_audit || status=1 ;;
    images) run_images ;;
    all) run_gitleaks || status=1; run_trivy || status=1; run_audit || status=1 ;;
    *) echo "usage: $0 gitleaks|trivy|audit|all|images" >&2; exit 2 ;;
esac
[ "$status" = 0 ] && echo "Scanners: clean" || echo "Scanners: FAILED (see output above and $OUT)"
exit "$status"
