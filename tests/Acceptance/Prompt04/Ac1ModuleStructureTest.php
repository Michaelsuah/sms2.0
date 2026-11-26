<?php

declare(strict_types=1);

use App\Support\Database\CentralModel;
use App\Support\Database\TenantModel;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;

// AC1: the module structure ADR is approved by chief-architect, and the structure it fixes is in place.

$root = dirname(__DIR__, 3);

test('ADR 0004 (module structure) exists and records chief-architect approval', function () use ($root) {
    $adr = file_get_contents($root.'/docs/adr/0004-module-structure.md');

    expect($adr)->toContain('Status: Accepted')
        ->and($adr)->toMatch('/Approved by: chief-architect/')
        ->and($adr)->toContain('app/Modules/<Module>/')
        ->and($adr)->toContain('implementation recommendation');
});

test('ADRs 0005 to 0007 exist and are accepted', function (string $file) use ($root) {
    expect(file_get_contents($root.'/docs/adr/'.$file))->toContain('Status: Accepted');
})->with(['0005-audit-idempotency-money.md', '0006-files-encryption-logging.md', '0007-exports-publication-errors.md']);

test('the default connection is "central" and the tenant connection has no database until Prompt 05', function () {
    expect(config('database.default'))->toBe('central')
        ->and(DB::connection()->getName())->toBe('central')
        ->and(config('database.connections.tenant.database'))->toBeNull()
        ->and(config('database.connections.tenant.url'))->toBeNull()
        ->and(config('database.connections.central.database'))->toStartWith('alt_central_testing')
        // config/database.php defines no "mysql" connection (the framework's own default list may still add one).
        ->and(file_get_contents(config_path('database.php')))->not->toContain("'mysql' => [");
});

test('base models pin their connection', function () {
    $central = new class extends CentralModel {};
    $tenant = new class extends TenantModel {};

    expect($central->getConnectionName())->toBe('central')
        ->and($tenant->getConnectionName())->toBe('tenant')
        ->and(fn () => $central->setConnection('tenant'))->toThrow(LogicException::class)
        ->and(fn () => $tenant->setConnection('central'))->toThrow(LogicException::class);
});

test('the default migrations live in database/migrations/central', function () use ($root) {
    expect(glob($root.'/database/migrations/*.php'))->toBe([])
        ->and(file_exists($root.'/database/migrations/central/0001_01_01_000000_create_users_table.php'))->toBeTrue();
});

test('module providers come from config and must extend ModuleServiceProvider', function () {
    expect(config('alt.modules'))->toBeArray()
        ->and(fn () => ModuleRegistry::register(app(), [stdClass::class]))->toThrow(InvalidArgumentException::class);
});
