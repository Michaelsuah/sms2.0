# Local development/test only (Prompt 05, IR-01, ADR 0008). Production equivalent: docs/runbooks/tenancy-database-accounts.md.
#
# Creates the provisioning account, which creates each school database and that school's own MySQL user. It is
# separate from the runtime account alt_app and has no rights on alt_central. It also removes the school-database
# rights that alt_app had before Prompt 05, so the central runtime user can never read a school schema.
#
# Runs in two ways, both idempotent:
#   - sourced by the MySQL entrypoint on first start of an empty data directory;
#   - on an existing development volume: make tenancy-accounts (runs this file inside the mysql container).
# Passwords come from the mounted Docker secrets; none appears in this repository or on a command line.
alt_prov_password="$(cat /run/secrets/mysql_provisioner_password)"
case "$alt_prov_password" in
    '' | *[!A-Za-z0-9._-]*) echo 'mysql_provisioner_password must be letters, digits, dot, underscore or hyphen' >&2; false ;;
esac
# Backslashes escape "_", a wildcard in GRANT patterns. CREATE USER is global by nature in MySQL; ALL ... WITH GRANT
# OPTION is limited to the alt\_tenant\_% schemas so the account can hand exactly one schema to each school user.
MYSQL_PWD="$(cat /run/secrets/mysql_root_password)" mysql --protocol=socket -uroot mysql <<SQL
CREATE USER IF NOT EXISTS 'alt_provisioner'@'%' IDENTIFIED BY '${alt_prov_password}';
ALTER USER 'alt_provisioner'@'%' IDENTIFIED BY '${alt_prov_password}';
GRANT CREATE USER ON *.* TO 'alt_provisioner'@'%';
GRANT ALL PRIVILEGES ON \`alt\\_tenant\\_%\`.* TO 'alt_provisioner'@'%' WITH GRANT OPTION;
REVOKE IF EXISTS ALL PRIVILEGES ON \`alt\\_tenant\\_%\`.* FROM 'alt_app'@'%' IGNORE UNKNOWN USER;
SQL
unset alt_prov_password
