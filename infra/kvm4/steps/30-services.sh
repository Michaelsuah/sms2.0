# shellcheck shell=bash
# MySQL, Redis, PHP-FPM, Nginx + TLS, Supervisor queues, scheduler, log rotation.
step_services() {
    install_template /etc/mysql/mysql.conf.d/zz-sms20.cnf 644 mysql-sms20.cnf
    if changed /etc/mysql; then run systemctl restart mysql; fi
    install_template /etc/redis/conf.d/sms20.conf 644 redis-sms20.conf
    if [[ "$PLAN" == 1 ]] || ! grep -q '^include /etc/redis/conf.d/\*.conf' /etc/redis/redis.conf; then
        run sh -c "echo 'include /etc/redis/conf.d/*.conf' >> /etc/redis/redis.conf"
    fi
    if changed /etc/redis; then run systemctl restart redis-server; fi
    id "$APP_USER" >/dev/null 2>&1 || run adduser --system --group --home "$APP_DIR" --shell /usr/sbin/nologin "$APP_USER"
    install_template "/etc/php/${PHP_VERSION}/fpm/pool.d/sms20.conf" 644 php-fpm-pool.conf
    if changed /etc/php; then run systemctl restart "php${PHP_VERSION}-fpm"; fi
    # TLS (review should-fix 7): the certificate is obtained with certbot --webroot, which never edits the site file, so
    # a re-run installs the same file again. On the very first run a bootstrap site answers the ACME challenge only.
    run mkdir -p /var/www/letsencrypt
    run ln -sfn /etc/nginx/sites-available/sms20.conf /etc/nginx/sites-enabled/sms20.conf
    run rm -f /etc/nginx/sites-enabled/default
    if [[ "$PLAN" != 1 && ! -e "/etc/letsencrypt/live/$APP_DOMAIN/fullchain.pem" ]]; then
        install_template /etc/nginx/sites-available/sms20.conf 644 nginx-site-bootstrap.conf
        run nginx -t; run systemctl reload nginx
        run certbot certonly --webroot -w /var/www/letsencrypt --non-interactive --agree-tos -m "$CERTBOT_EMAIL" -d "$APP_DOMAIN" \
            --deploy-hook "systemctl reload nginx"
    elif [[ "$PLAN" == 1 ]]; then
        run certbot certonly --webroot -w /var/www/letsencrypt --non-interactive --agree-tos -m "$CERTBOT_EMAIL" -d "$APP_DOMAIN" --deploy-hook "systemctl reload nginx"
    fi
    install_template /etc/nginx/sites-available/sms20.conf 644 nginx-site.conf
    if changed /etc/nginx; then run nginx -t; run systemctl reload nginx; fi
    run mkdir -p /var/log/sms20
    run chown "$APP_USER:$APP_USER" /var/log/sms20
    install_template /etc/supervisor/conf.d/sms20-queues.conf 644 supervisor-queues.conf
    if changed /etc/supervisor; then run supervisorctl reread; run supervisorctl update; fi
    install_template /etc/cron.d/sms20-scheduler 644 cron-scheduler
    install_template /etc/logrotate.d/sms20 644 logrotate-sms20
}
