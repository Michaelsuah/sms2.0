# shellcheck shell=bash
# Nginx + certbot, PHP-FPM, Redis, Supervisor, restic and the monitoring packages. MySQL 8.4 LTS comes from the MySQL
# APT repository (same version as development, ADR 0001); the operator adds that repository first (runbook step 3).
# PHP_VERSION must match ADR 0001; the PHP package source is fixed in Prompt 43.
step_packages() {
    run apt-get update
    apt_install nginx certbot python3-certbot-nginx redis-server supervisor restic jq curl gnupg \
        "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-redis" \
        "php${PHP_VERSION}-intl" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-gd" "php${PHP_VERSION}-bcmath" "php${PHP_VERSION}-mbstring" \
        "php${PHP_VERSION}-xml" "php${PHP_VERSION}-curl" \
        prometheus prometheus-alertmanager prometheus-node-exporter prometheus-blackbox-exporter \
        prometheus-mysqld-exporter prometheus-redis-exporter
    if [[ "$PLAN" != 1 ]] && ! dpkg -s mysql-server >/dev/null 2>&1; then
        die "install MySQL 8.4 LTS from the MySQL APT repository first (docs/runbooks/kvm4-provisioning.md step 3), then re-run"
    fi
}
