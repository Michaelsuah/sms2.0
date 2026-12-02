<?php

declare(strict_types=1);

// Prompt 11 AC4 (INF-01, D-05, D-54; CLAUDE.md rule 8): "The KVM 4 runbook and scripts are complete, reviewed and
// authorization-gated." The refusals are executed for real by tests/infra/run.sh (make infra-test, as root in a
// throw-away container). This test pins the gate's position and the runbook's coverage of every Prompt 11 task 7 item.

function p11Text(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/'.$path);
}

test('the provisioning script checks root, the authorization record and D-54 before any step', function () {
    $script = p11Text('infra/kvm4/provision.sh');
    $steps = strpos($script, 'for step in hardening packages storage services backup monitoring');

    expect($steps)->toBeInt()
        ->and(strpos($script, 'require_authorization "infra/kvm4/provision.sh"'))->toBeLessThan($steps)
        ->and(strpos($script, "\nrequire_root"))->toBeLessThan($steps)
        ->and(strpos($script, "\nrefuse_live_media"))->toBeLessThan($steps);
});

test('the gate needs a committed, pushed, unexpired AfroLandTech record naming the script and the exact host, on that host', function () {
    expect(p11Text('infra/kvm4/lib/common.sh'))
        ->toContain('ls-files --error-unmatch')
        ->toContain('*AUTHORIZED*')
        ->toContain('branch -r --contains "$commit"')
        ->toContain('status --porcelain --untracked-files=all -- infra')
        ->toContain('grep -qxF "Authorizes: $script" "$file"')
        ->toContain('grep -qxF "Host: ${TARGET_HOSTNAME:?}" "$file"')
        ->toContain('the authorization record expired on')
        ->toContain('[[ "$(hostname)" == "$TARGET_HOSTNAME" ]]')
        // The environment file is data, never executed (security review S11-8).
        ->and(p11Text('infra/kvm4/provision.sh'))->toContain('load_env "$ENV_FILE"')->not->toContain('source "$ENV_FILE"');
});

test('measured sizes and AfroLandTech choices are required inputs, never defaults', function () {
    expect(p11Text('infra/kvm4/provision.sh'))
        ->toContain('require_vars TARGET_HOSTNAME ADMIN_USER ADMIN_SSH_PUBKEY_FILE APP_DOMAIN CERTBOT_EMAIL MYSQL_INNODB_BUFFER_POOL_SIZE')
        ->toContain("grep -q 'MEASURE-ME'");
});

test('the provisioning runbook covers every Prompt 11 task 7 item', function (string $item) {
    expect(mb_strtolower(p11Text('docs/runbooks/kvm4-provisioning.md')))->toContain(mb_strtolower($item));
})->with(['SSH keys only', 'UFW', 'fail2ban', 'unattended', 'certbot', 'PHP-FPM', 'innodb_buffer_pool_size', 'Redis', 'Supervisor',
    'notifications, sync, billing, aggregation, reports, default', 'scheduler', 'logrotate', 'monitoring', 'backup timers', '§19.2.3',
    'D-54', 'authorization record', 'idempotent']);

test('the backup, restore, key and alert runbooks exist', function (string $runbook) {
    expect(p11Text("docs/runbooks/{$runbook}.md"))->not->toBe('');
})->with(['backup-and-restore', 'restore-single-school', 'restore-full-platform', 'backup-key-management', 'monitoring-alerts', 'kvm4-provisioning']);
