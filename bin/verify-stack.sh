#!/usr/bin/env bash
# Verifies the running development stack and repository integrity (Prompt 00 acceptance criteria that need the
# real containers). Read-only, except for one test email and one queued job. Prints PASS/FAIL per check.
set -uo pipefail
cd "$(dirname "$0")/.."
export GID="${GID:-$(id -g)}"
dc() { docker compose -f compose.yaml -f compose.dev.yaml "$@"; }
fails=0
check() { # check <label> <command...>
    local label="$1"; shift
    if "$@" >/dev/null 2>&1; then echo "PASS  $label"; else echo "FAIL  $label"; fails=$((fails + 1)); fi
}
# SQL as the MySQL root user; the password stays inside the container.
sql_root() { dc exec -T mysql sh -c 'MYSQL_PWD="$(cat /run/secrets/mysql_root_password)" mysql -h 127.0.0.1 -uroot -N -B -e "$1"' sh "$1"; }
tinker() { dc exec -T app php artisan tinker --execute="$1"; }
http() { curl -s -o /dev/null -w '%{http_code}' "$1"; }

has() { grep -q -- "$2" <<<"$1"; }        # has <text> <pattern>; no pipes, so no SIGPIPE surprises
lacks() { [ -n "$1" ] && ! grep -Eq -- "$2" <<<"$1"; } # fails closed on empty input

services='app queue scheduler web mysql redis vite mailpit'
all_healthy() {
    local svc
    for svc in $services; do
        [ "$(docker inspect -f '{{.State.Health.Status}}' "$(dc ps -q "$svc")")" = healthy ] || return 1
    done
}
non_root() {
    local svc id uid
    for svc in $services; do
        id="$(dc ps -q "$svc")"
        # Mailpit has no shell tools, so fall back to its configured user.
        uid="$(dc exec -T "$svc" id -u 2>/dev/null)" || uid="$(docker inspect -f '{{.Config.User}}' "$id")"
        uid="${uid%%:*}"
        [[ "$uid" =~ ^[0-9]+$ ]] && [ "$uid" -ne 0 ] || return 1
        has "$(docker inspect -f '{{.HostConfig.SecurityOpt}}' "$id")" no-new-privileges || return 1
    done
}
not_published() {
    local id; id="$(dc ps -q "$1")"
    [ -n "$id" ] && [ "$(docker inspect -f '{{len .HostConfig.PortBindings}}' "$id")" = 0 ]
}
localhost_only() {
    # Allowlist: every published binding must name 127.0.0.1 (an empty HostIp means all interfaces).
    local ips; ips="$(docker inspect -f '{{range $p, $b := .HostConfig.PortBindings}}{{range $b}}[{{.HostIp}}]{{println}}{{end}}{{end}}' $(dc ps -q) | grep -v '^$')"
    [ -n "$ips" ] && ! grep -qvFx '[127.0.0.1]' <<<"$ips"
}
no_socket() { lacks "$(docker inspect $(dc ps -q))" 'docker\.sock'; }
secrets_masked() {
    # Positive controls first, so a broken exec cannot look like a denied read.
    local svc
    for svc in app queue scheduler vite; do
        dc exec -T "$svc" test -r artisan || return 1
        [ -z "$(dc exec -T "$svc" ls -A docker/secrets)" ] || return 1
    done
    dc exec -T web test -r /var/www/html/public/index.php && ! dc exec -T web test -e /var/www/html/.env
}
databases() { [ "$(sql_root "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name IN ('alt_central','alt_tenant_demo1','alt_tenant_demo2','alt_tenant_demo3','alt_central_testing')")" = 5 ]; }
grants_minimal() {
    local g; g="$(sql_root "SHOW GRANTS FOR 'alt_app'@'%'")"
    [ "$(wc -l <<<"$g")" = 3 ] && has "$g" 'GRANT USAGE ON \*\.\*' \
        && has "$g" 'alt\\\\*_central`' && has "$g" 'alt\\\\*_tenant\\\\*_%`' && lacks "$g" 'GRANT OPTION'
}
app_denied_outside() { has "$(tinker 'DB::select("select 1"); try { DB::select("select * from mysql.user"); echo "READ"; } catch (Throwable $e) { echo str_contains($e->getMessage(), "denied") ? "REFUSED_BY_MYSQL" : "OTHER"; }')" REFUSED_BY_MYSQL; }
migrated() {
    local s t; s="$(dc exec -T app php artisan migrate:status --no-ansi)"
    for t in users cache jobs; do has "$s" "create_${t}_table.*Ran" || return 1; done
}
no_forbidden_packages() {
    local p
    [ -d node_modules/vite ] || return 1
    for p in alpinejs bootstrap jquery react vue; do [ ! -e "node_modules/$p" ] || return 1; done
}
phpmyadmin_optional() { lacks "$(dc config --services)" '^phpmyadmin$'; }
on_main() { [ "$(git symbolic-ref --short HEAD)" = main ] && git rev-parse --verify -q refs/heads/main; }
built_assets() {
    local f; f="$(grep -oE -m1 'assets/[^"]+\.css' public/build/manifest.json)"
    [ -n "$f" ] && [ "$(http "http://127.0.0.1:8080/build/$f")" = 200 ]
}
welcome() { has "$(curl -s http://127.0.0.1:8080/)" 'AfroLandTech SMS 2.0 — development'; }
php_blocked() { [ "$(http http://127.0.0.1:8080/other.php)" = 403 ] && [ "$(http http://127.0.0.1:8080/.env)" = 403 ]; }
mail() {
    local subject="verify-$RANDOM$RANDOM"
    tinker "Mail::raw('Development check', fn (\$m) => \$m->to('dev@sms20.test')->subject('$subject'));"
    for _ in 1 2 3 4 5; do has "$(curl -s 'http://127.0.0.1:8025/api/v1/messages')" "$subject" && return 0; sleep 1; done; return 1
}
queue_works() {
    # Sets a cache key, queues its removal, and waits for the worker container to remove it.
    local key="verify-$RANDOM$RANDOM" since; since="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    has "$(tinker "echo config('cache.default').'/'.config('queue.default');")" '^redis/redis' || return 1
    has "$(tinker "Cache::put('$key', 'waiting', 300); echo Cache::get('$key');")" waiting || return 1
    tinker "Artisan::queue('cache:forget', ['key' => '$key']);"
    for _ in $(seq 10); do has "$(tinker "echo Cache::get('$key', 'removed');")" removed && break; sleep 1; done
    # The worker container itself must report the job done.
    has "$(dc logs --no-color --since "$since" queue)" 'QueuedCommand.*DONE' && has "$(tinker "echo Cache::get('$key', 'removed');")" removed
}
doc_checksum() { echo '4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3  docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx' | sha256sum -c; }
# The execution register is meant to change with every prompt; everything else planned must be intact.
preexisting_intact() { sha256sum -c --quiet <<<"$(grep -v IMPLEMENTATION_PROMPT_EXECUTION_REGISTER docs/evidence/PROMPT_00/preexisting-files.sha256)"; }
no_secrets_tracked() { lacks "$(git ls-files)" '(^|/)\.env$|(^|/)\.env\.(local|production|staging|prod|backup|testing)$|docker/secrets/.*\.txt$|\.(key|pem)$|(^|/)auth\.json$'; }

check "AC1 every service is healthy" all_healthy
check "AC2 /up returns 200 through Nginx" [ "$(http http://127.0.0.1:8080/up)" = 200 ]
check "AC2 welcome page loads through Nginx" welcome
check "AC2 built Vite assets are served" built_assets
check "AC4 no alpinejs, bootstrap or jquery installed" no_forbidden_packages
check "AC5 central, three tenant and testing databases exist" databases
check "AC6 architecture document checksum matches" doc_checksum
check "AC6 pre-existing planning, .claude and CLAUDE.md files intact" preexisting_intact
check "AC7 a commit exists on main" on_main
check "TEN-08 phpMyAdmin is not part of the default stack" phpmyadmin_optional
check "S10 containers are non-root with no-new-privileges" non_root
check "S10 MySQL is not published" not_published mysql
check "S10 Redis is not published" not_published redis
check "S10 published ports bind to 127.0.0.1 only" localhost_only
check "S10 no Docker socket mounts" no_socket
check "S10 app cannot read secret files; web cannot read .env" secrets_masked
check "S10 app database user has only the two schema grants" grants_minimal
check "S10 app database user is denied outside its schemas" app_denied_outside
check "S10 Nginx refuses other .php and dot files" php_blocked
check "S10 no secrets tracked by git" no_secrets_tracked
check "T13 central migrations have run" migrated
check "T13 test email reaches Mailpit" mail
check "T13 queue worker processes a job" queue_works
check "T13 schedule:list runs in the scheduler container" dc exec -T scheduler php artisan schedule:list
echo
if [ "$fails" -eq 0 ]; then echo "All checks passed."; else echo "$fails check(s) failed."; exit 1; fi
