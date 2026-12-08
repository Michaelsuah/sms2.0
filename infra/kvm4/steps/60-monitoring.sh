# shellcheck shell=bash
# Monitoring (ADR 0015): the same rules and scrape configuration as locally, every component bound to 127.0.0.1.
# No dashboard or endpoint is reachable from the internet (UFW allows 22/80/443 only; nginx does not proxy them).
step_monitoring() {
    install_content /etc/prometheus/prometheus.yml 644 "$(sed -e 's/alertmanager:9093/127.0.0.1:9093/; s/node-exporter:9100/127.0.0.1:9100/; s/mysqld-exporter:9104/127.0.0.1:9104/; s/redis-exporter:9121/127.0.0.1:9121/; s/blackbox-exporter:9115/127.0.0.1:9115/' "$REPO_ROOT/infra/monitoring/prometheus/prometheus.yml")"
    install_content /etc/prometheus/rules/alerts.yml 644 "$(<"$REPO_ROOT/infra/monitoring/prometheus/rules/alerts.yml")"
    install_content /etc/prometheus/targets/http.yml 644 "- targets: [\"https://${APP_DOMAIN}/up\"]
  labels: { service: app }"
    install_content /etc/prometheus/targets/tls.yml 644 "- targets: [\"${APP_DOMAIN}:443\"]"
    # Prompt 14: the tile service is probed through Nginx once a production map release is active (MAP_TILES_ENABLED=1
    # in the provisioning env file). None can be registered before EV-12 is closed (Q-135), so the default is no target.
    if [[ "${MAP_TILES_ENABLED:-0}" == 1 ]]; then
        install_content /etc/prometheus/targets/tiles.yml 644 "- targets: [\"https://${APP_DOMAIN}/tiles/health\"]
  labels: { service: tiles }"
    else
        install_content /etc/prometheus/targets/tiles.yml 644 "[]"
    fi
    install_content /etc/prometheus/blackbox.yml 644 "$(<"$REPO_ROOT/infra/monitoring/blackbox/blackbox.yml")"
    install_template /etc/prometheus/alertmanager.yml 640 alertmanager.yml.template
    run chgrp prometheus /etc/prometheus/alertmanager.yml   # S11-10: readable by the service, not by everyone
    install_content /etc/default/prometheus 644 'ARGS="--web.listen-address=127.0.0.1:9090 --storage.tsdb.retention.time=30d"'
    install_content /etc/default/prometheus-alertmanager 644 'ARGS="--web.listen-address=127.0.0.1:9093 --cluster.listen-address="'
    install_content /etc/default/prometheus-node-exporter 644 'ARGS="--web.listen-address=127.0.0.1:9100 --collector.textfile.directory=/var/lib/node-exporter/textfile/backup --collector.textfile.directory=/var/lib/node-exporter/textfile/app"'
    install_content /etc/default/prometheus-blackbox-exporter 644 'ARGS="--config.file=/etc/prometheus/blackbox.yml --web.listen-address=127.0.0.1:9115"'
    install_content /etc/default/prometheus-mysqld-exporter 644 'ARGS="--web.listen-address=127.0.0.1:9104 --config.my-cnf=/etc/mysql/sms20-monitor.cnf"'
    install_content /etc/default/prometheus-redis-exporter 644 'ARGS="--web.listen-address=127.0.0.1:9121 --redis.addr=redis://127.0.0.1:6379"'
    [[ "$PLAN" == 1 || -s /etc/mysql/sms20-monitor.cnf ]] || die "/etc/mysql/sms20-monitor.cnf (account alt_monitor) is missing (docs/runbooks/backup-and-restore.md)"
    run chown "$APP_USER:$APP_USER" /var/lib/node-exporter/textfile/app
    if changed /etc/prometheus || changed /etc/default; then
        run systemctl restart prometheus prometheus-alertmanager prometheus-node-exporter prometheus-blackbox-exporter prometheus-mysqld-exporter prometheus-redis-exporter
    fi
}
