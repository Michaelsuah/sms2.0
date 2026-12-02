# shellcheck shell=bash
# Ubuntu hardening: admin user with SSH keys only, UFW 22/80/443, fail2ban, unattended security updates.
step_hardening() {
    apt_install ufw fail2ban unattended-upgrades
    if ! id "$ADMIN_USER" >/dev/null 2>&1; then run adduser --disabled-password --gecos "" "$ADMIN_USER"; run usermod -aG sudo "$ADMIN_USER"; fi
    [[ -r "$ADMIN_SSH_PUBKEY_FILE" || "$PLAN" == 1 ]] || die "ADMIN_SSH_PUBKEY_FILE is not readable"
    if [[ "$PLAN" != 1 ]]; then
        install_content "/home/$ADMIN_USER/.ssh/authorized_keys" 600 "$(<"$ADMIN_SSH_PUBKEY_FILE")"
        run chown -R "$ADMIN_USER:$ADMIN_USER" "/home/$ADMIN_USER/.ssh"; run chmod 700 "/home/$ADMIN_USER/.ssh"
    fi
    install_template /etc/ssh/sshd_config.d/10-sms20.conf 644 sshd-hardening.conf
    if changed /etc/ssh/sshd_config.d; then run sshd -t; run systemctl reload ssh; fi
    run ufw default deny incoming
    run ufw default allow outgoing
    run ufw limit 22/tcp   # rate-limited SSH (S11-20)
    run ufw allow 80/tcp
    run ufw allow 443/tcp
    run ufw --force enable
    install_template /etc/fail2ban/jail.d/sms20.local 644 fail2ban-jail.local
    if changed /etc/fail2ban; then run systemctl restart fail2ban; fi
    install_template /etc/apt/apt.conf.d/52sms20-unattended-upgrades 644 unattended-upgrades.conf
    run systemctl enable --now unattended-upgrades
}
