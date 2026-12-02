<?php

declare(strict_types=1);

use App\Modules\Backup\Exports\ManualExportUnavailable;
use App\Modules\Backup\Exports\TenantExportPipeline;
use App\Modules\Backup\Models\ExportTrigger;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Artisan;

// Prompt 11 AC1 (BAK-01, §19.3, D-36): "Nightly full backups, binlog shipping (15 min), encrypted off-host copy and
// retention implemented." Behaviour is proven end to end by tests/backup/run.sh (make backup-test): a real nightly run,
// an encrypted artefact per database read back from the off-server repository, binlog shipping and the retention test
// with a simulated calendar. This test pins the configuration those runs use, so it cannot drift from §19.3.

function p11Repo(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/'.$path);
}

test('the agent defaults are the §19.3 targets: 15-minute binlogs, retention 14 daily / 8 weekly / 12 monthly', function () {
    expect(p11Repo('infra/backup/lib/common.sh'))
        ->toContain(': "${ALT_BACKUP_BINLOG_INTERVAL_MINUTES:=15}"')
        ->toContain(': "${ALT_BACKUP_KEEP_DAILY:=14}"')
        ->toContain(': "${ALT_BACKUP_KEEP_WEEKLY:=8}"')
        ->toContain(': "${ALT_BACKUP_KEEP_MONTHLY:=12}"');
});

test('the nightly run covers the central database, every school through the export pipeline, files and retention', function () {
    preg_match('/^nightly\(\) \{(.*?)^\}/ms', p11Repo('infra/backup/bin/alt-backup'), $m);

    // Each step runs as its own agent process (review B1), so a failure in one is recorded and reported.
    expect($m[1])->toContain('"$SELF" central scheduled')
        ->toContain('enqueue_scheduled_exports')
        ->toContain('"$SELF" exports')
        ->toContain('"$SELF" files')
        ->toContain('"$SELF" prune');
});

test('on the KVM 4 host the timers run nightly and every 15 minutes', function () {
    expect(p11Repo('infra/kvm4/files/systemd/alt-backup-binlog.timer'))->toContain('OnCalendar=*:0/15')
        ->and(p11Repo('infra/kvm4/files/systemd/alt-backup-nightly.timer'))->toContain('OnCalendar=*-*-* ${BACKUP_NIGHTLY_AT}:00 UTC');
});

test('every artefact is encrypted before it leaves the host and stored at a separate destination', function () {
    $compose = p11Repo('compose.yaml');

    // restic encrypts client-side; its key is a git-ignored secret file, never in the repository or the backups.
    expect($compose)->toContain('RESTIC_REPOSITORY: rest:http://offsite:8000/sms20')
        ->toContain('restic_password: { file: ./docker/secrets/restic_password.txt }')
        ->and(p11Repo('.gitignore'))->toContain('/docker/secrets/*.txt')
        // The simulated provider sits on its own network that only the agent joins.
        ->and(preg_match('/^  offsite:\n(?:    .*\n)*?    networks: \[offsite\]/m', $compose))->toBe(1)
        // The plain local copy is removed as soon as it is stored.
        ->and(p11Repo('infra/backup/lib/dump.sh'))->toContain('rm -rf "${dir:?}"')
        ->and(p11Repo('infra/backup/lib/dump.sh'))->toContain('EXIT_HOOKS+=(drop_staging_dir)');
});

test('a central backup can be taken before a deployment and the gate requires it', function () {
    expect(p11Repo('infra/backup/bin/alt-backup'))->toContain('^(scheduled|pre_deployment)$')
        ->and(Artisan::all())->toHaveKey('backup:assert-recent');
});

test('no manual export trigger exists before the D-45 approval workflow (Prompt 13)', function () {
    expect(fn () => app(TenantExportPipeline::class)->request(new Tenant, ExportTrigger::Manual))->toThrow(ManualExportUnavailable::class);
});
