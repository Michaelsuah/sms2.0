# Sourced by the MySQL entrypoint on first start of an empty data directory. Local development/test only.
# Creates the least-privilege application user. MYSQL_PASSWORD is loaded by the entrypoint from the
# mysql_app_password secret (MYSQL_PASSWORD_FILE), so no password appears in this repository.
# Backslashes escape "_" because it is a wildcard in GRANT patterns. There is no GRANT OPTION and no global privilege.
if [ -z "${MYSQL_PASSWORD:-}" ]; then
    mysql_error 'mysql_app_password secret is empty'
fi
case "$MYSQL_PASSWORD" in
    *[!A-Za-z0-9._-]*) mysql_error 'mysql_app_password may only contain letters, digits, dot, underscore and hyphen' ;;
esac
docker_process_sql --database=mysql <<SQL
CREATE USER IF NOT EXISTS 'alt_app'@'%' IDENTIFIED BY '${MYSQL_PASSWORD}';
GRANT ALL PRIVILEGES ON \`alt\\_central\`.* TO 'alt_app'@'%';
GRANT ALL PRIVILEGES ON \`alt\\_tenant\\_%\`.* TO 'alt_app'@'%';
SQL
