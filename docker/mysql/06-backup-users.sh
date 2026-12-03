# Local development/test only (Prompt 11, ADR 0014). Production equivalent: docs/runbooks/backup-and-restore.md.
#
# Creates the three operational MySQL accounts. None of them is used by the web application.
#   alt_backup  - backup agent: reads every database (logical dumps), streams binary logs, and records its runs. It can
#                 write ONLY the central backup_runs, export_jobs, restore_drills and tenant_export_downloads tables.
#   alt_restore - backup agent restores and the application's restore verifier: full rights on `alt\_restore\_%`
#                 schemas only, so a restore can never touch a live school or the central database.
#   alt_monitor - mysqld-exporter: server status only (PROCESS, REPLICATION CLIENT); no data and no statement text.
#
# Runs in two ways, both idempotent:
#   - sourced by the MySQL entrypoint on first start of an empty data directory (central tables do not exist yet,
#     so the table grants are skipped);
#   - make backup-accounts (after migrations): runs this file inside the mysql container and adds the table grants.
# Passwords come from the mounted Docker secrets; none appears in this repository or on a command line.
for alt_secret in mysql_backup_password mysql_restore_password mysql_monitor_password; do
    case "$(cat "/run/secrets/$alt_secret")" in
        '' | *[!A-Za-z0-9._-]*) echo "$alt_secret must be letters, digits, dot, underscore or hyphen" >&2; false ;;
    esac
done
alt_root_sql() { MYSQL_PWD="$(cat /run/secrets/mysql_root_password)" mysql --protocol=socket -uroot -N -B mysql "$@"; }

alt_root_sql <<SQL
CREATE USER IF NOT EXISTS 'alt_backup'@'%' IDENTIFIED BY '$(cat /run/secrets/mysql_backup_password)';
ALTER USER 'alt_backup'@'%' IDENTIFIED BY '$(cat /run/secrets/mysql_backup_password)';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT, RELOAD, REPLICATION CLIENT, REPLICATION SLAVE ON *.* TO 'alt_backup'@'%';
CREATE USER IF NOT EXISTS 'alt_restore'@'%' IDENTIFIED BY '$(cat /run/secrets/mysql_restore_password)';
ALTER USER 'alt_restore'@'%' IDENTIFIED BY '$(cat /run/secrets/mysql_restore_password)';
GRANT ALL PRIVILEGES ON \`alt\\_restore\\_%\`.* TO 'alt_restore'@'%';
GRANT REPLICATION_APPLIER, SESSION_VARIABLES_ADMIN ON *.* TO 'alt_restore'@'%';
CREATE USER IF NOT EXISTS 'alt_monitor'@'%' IDENTIFIED BY '$(cat /run/secrets/mysql_monitor_password)' WITH MAX_USER_CONNECTIONS 3;
ALTER USER 'alt_monitor'@'%' IDENTIFIED BY '$(cat /run/secrets/mysql_monitor_password)' WITH MAX_USER_CONNECTIONS 3;
GRANT PROCESS, REPLICATION CLIENT ON *.* TO 'alt_monitor'@'%';
REVOKE IF EXISTS SELECT ON performance_schema.* FROM 'alt_monitor'@'%';
SQL

# Table grants on each central database that already has the Prompt 11 tables (alt_central; alt_central_testing in the
# test stack). The tables exist only after migrations, hence the second run through make backup-accounts.
for alt_db in $(alt_root_sql -e "SELECT DISTINCT table_schema FROM information_schema.tables WHERE table_name = 'backup_runs' AND table_schema IN ('alt_central', 'alt_central_testing')"); do
    alt_root_sql <<SQL
GRANT INSERT, UPDATE ON \`$alt_db\`.\`backup_runs\` TO 'alt_backup'@'%';
GRANT INSERT, UPDATE ON \`$alt_db\`.\`export_jobs\` TO 'alt_backup'@'%';
GRANT UPDATE ON \`$alt_db\`.\`restore_drills\` TO 'alt_backup'@'%';
SQL
    # Prompt 13 (D13-1): stage export downloads (status, staged file, checksum). Only where the table exists.
    if [[ "$(alt_root_sql -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$alt_db' AND table_name = 'tenant_export_downloads'")" == 1 ]]; then
        alt_root_sql -e "GRANT UPDATE ON \`$alt_db\`.\`tenant_export_downloads\` TO 'alt_backup'@'%'"
    fi
    echo "alt_backup: record grants on $alt_db"
done
unset alt_secret alt_db
unset -f alt_root_sql
