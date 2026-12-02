#!/usr/bin/env bash
# Creates the local-only secret files and .env for development. Never overwrites an existing file and never
# prints a value. Not for staging or production.
set -euo pipefail
cd "$(dirname "$0")/.."

random_hex() { od -An -N24 -tx1 /dev/urandom | tr -d ' \n'; }

secrets=docker/secrets
new_password=0
chmod 700 "$secrets"
# Prompt 11 (ADR 0014): backup, restore and monitoring accounts, and the restic repository key. The restic key is
# never stored with the backups it protects (SEC-02); losing it makes every backup unreadable, so production keeps a
# second escrowed copy (docs/runbooks/backup-key-management.md).
for name in mysql_root_password mysql_app_password mysql_provisioner_password mysql_backup_password mysql_restore_password mysql_monitor_password restic_password; do
    file="$secrets/$name.txt"
    if [ -s "$file" ]; then
        echo "kept     $file"
    else
        # 0444 inside a 0700 directory: the non-root MySQL container (uid 999) can read its mounted secret,
        # other host users cannot reach the file.
        rm -f "$file"
        random_hex > "$file"
        # The provisioner password is appended to .env below, so only the other two can leave .env out of step.
        case "$name" in mysql_root_password | mysql_app_password) new_password=1 ;; esac
        chmod 444 "$file"
        echo "created  $file"
    fi
done

if [ -s .env ]; then
    echo "kept     .env"
    [ "$new_password" = 0 ] || echo "WARNING  a password was created but .env was kept: DB_PASSWORD may not match. Check it by hand." >&2
else
    umask 077
    app_key="base64:$(head -c 32 /dev/urandom | base64)"
    db_password="$(< "$secrets/mysql_app_password.txt")"
    while IFS= read -r line || [ -n "$line" ]; do
        case "$line" in
            APP_KEY=*) printf 'APP_KEY=%s\n' "$app_key" ;;
            ALT_FIELD_ENCRYPTION_KEY=*) printf 'ALT_FIELD_ENCRYPTION_KEY=base64:%s\n' "$(head -c 32 /dev/urandom | base64)" ;;
            APP_DEBUG=*) printf 'APP_DEBUG=true\n' ;;
            DB_PASSWORD=*) printf 'DB_PASSWORD=%s\n' "$db_password" ;;
            DB_PROVISIONER_PASSWORD=*) printf 'DB_PROVISIONER_PASSWORD=%s\n' "$(< "$secrets/mysql_provisioner_password.txt")" ;;
            *) printf '%s\n' "$line" ;;
        esac
    done < .env.example > .env
    echo "created  .env"
fi

# Prompt 04 (ADR 0006): an existing .env made before the sensitive-field key existed gets one appended. A key that
# is already set is never replaced, because values encrypted with it would become unreadable.
if ! grep -qE '^ALT_FIELD_ENCRYPTION_KEY=.+' .env; then
    sed -i '/^ALT_FIELD_ENCRYPTION_KEY=$/d' .env
    printf 'ALT_FIELD_ENCRYPTION_KEY=base64:%s\n' "$(head -c 32 /dev/urandom | base64)" >> .env
    echo "added    ALT_FIELD_ENCRYPTION_KEY to .env"
fi

# Prompt 05 (ADR 0008): the provisioning account is separate from the runtime account. An existing .env made before
# it existed gets it appended from the secret file. A value that is already set is never replaced.
if ! grep -qE '^DB_PROVISIONER_PASSWORD=.+' .env; then
    sed -i '/^DB_PROVISIONER_PASSWORD=$/d' .env
    grep -qE '^DB_PROVISIONER_USERNAME=' .env || printf 'DB_PROVISIONER_USERNAME=alt_provisioner\n' >> .env
    printf 'DB_PROVISIONER_PASSWORD=%s\n' "$(< "$secrets/mysql_provisioner_password.txt")" >> .env
    echo "added    DB_PROVISIONER_PASSWORD to .env"
fi

# Prompt 11 (ADR 0014): the restore verifier (php artisan backup:restore-tenant) uses the isolated-restore account,
# which has rights on alt_restore_* copies only. Appended from the secret file; an existing value is never replaced.
if ! grep -qE '^DB_RESTORE_PASSWORD=.+' .env; then
    sed -i '/^DB_RESTORE_PASSWORD=$/d' .env
    grep -qE '^DB_RESTORE_USERNAME=' .env || printf 'DB_RESTORE_USERNAME=alt_restore\n' >> .env
    printf 'DB_RESTORE_PASSWORD=%s\n' "$(< "$secrets/mysql_restore_password.txt")" >> .env
    echo "added    DB_RESTORE_PASSWORD to .env"
fi

# Prompt 11: mysqld-exporter reads its credentials from an option file (its distroless image has no shell).
if [ ! -s "$secrets/mysql_monitor.cnf" ]; then
    rm -f "$secrets/mysql_monitor.cnf"
    printf '[client]\nuser=alt_monitor\npassword=%s\nhost=mysql\nport=3306\n' "$(< "$secrets/mysql_monitor_password.txt")" > "$secrets/mysql_monitor.cnf"
    chmod 444 "$secrets/mysql_monitor.cnf"
    echo "created  $secrets/mysql_monitor.cnf"
fi
