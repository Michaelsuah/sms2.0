<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 03 task 2 (TEN-06, §9.4): code in app/Modules may not pick a database connection by a computed name.
// School databases are reached only through the Tenant Database Resolver. Prompt 05 refines this rule.

/** @return list<string> */
function dynamicConnectionCallsIn(string $source): array
{
    $tokens = array_values(array_filter(
        PhpToken::tokenize($source),
        fn (PhpToken $token) => ! $token->isIgnorable(),
    ));
    $found = [];

    foreach ($tokens as $i => $token) {
        $class = ltrim(strtolower($token->text), '\\');
        $isDbFacade = $token->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED])
            && in_array($class, ['db', 'illuminate\support\facades\db'], true);

        if (! $isDbFacade
            || ! ($tokens[$i + 1] ?? null)?->is(T_DOUBLE_COLON)
            || strtolower($tokens[$i + 2]->text ?? '') !== 'connection'
            || ! ($tokens[$i + 3] ?? null)?->is('(')) {
            continue;
        }

        $argument = $tokens[$i + 4] ?? null;
        $afterArgument = $tokens[$i + 5] ?? null;
        $isEmpty = $argument?->is(')');
        $isLiteral = $argument?->is(T_CONSTANT_ENCAPSED_STRING) && $afterArgument?->is([')', ',']);

        if (! $isEmpty && ! $isLiteral) {
            $found[] = "DB::connection with a dynamic name on line {$token->line}";
        }
    }

    return $found;
}

test('the scan finds dynamic connection names', function (string $code) {
    expect(dynamicConnectionCallsIn("<?php {$code}"))->not->toBe([]);
})->with([
    'DB::connection($name);',
    'DB::connection("tenant_".$id);',
    '\Illuminate\Support\Facades\DB::connection($school->database);',
    'DB::connection(config("x"));',
    'DB::connection(self::NAME);',
    'db::Connection($n);',
]);

test('the scan allows the default and literal connection names', function (string $code) {
    expect(dynamicConnectionCallsIn("<?php {$code}"))->toBe([]);
})->with([
    'DB::connection();',
    "DB::connection('mysql');",
    "DB::connection('mysql')->table('x')->get();",
    '$db->connection($name);',
    'Other::connection($name);',
    '$x = "DB::connection($name)";',
]);

test('app/Modules never names a database connection dynamically', function () {
    $violations = [];

    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app/Modules') as $file) {
        foreach (dynamicConnectionCallsIn($file->getContents()) as $call) {
            $violations[] = "{$file->getRelativePathname()}: {$call}";
        }
    }

    expect($violations)->toBe([]);
});

// Prompt 05 refinement (ADR 0008, IR-01): module code names only the "central" and "tenant" connections. The
// provisioning account ("provisioner") is used by the Tenancy provisioner alone, never to read school data.
test('app/Modules uses only the central and tenant connections; the provisioner only in TenantProvisioner', function () {
    $violations = [];
    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app/Modules') as $file) {
        preg_match_all("/connection\\(\\s*'([a-z_]+)'/", $file->getContents(), $matches);
        foreach ($matches[1] as $name) {
            $allowed = $name === 'central' || $name === 'tenant'
                || ($name === 'provisioner' && $file->getRelativePathname() === 'Tenancy/Actions/TenantProvisioner.php');
            if (! $allowed) {
                $violations[] = "{$file->getRelativePathname()}: {$name}";
            }
        }
    }

    expect($violations)->toBe([]);
});

// Security review S-4: only the resolver sets the tenant context. Anything else could re-scope cache keys and file
// paths to another school.
test('only TenantDatabaseResolver calls TenantContext::set()', function () {
    $callers = [];
    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/app') as $file) {
        if (preg_match('/->set\(\s*(null|\$active|\$previous)/', $file->getContents()) === 1 && ! str_ends_with($file->getRelativePathname(), 'Support/TenantDatabaseResolver.php')) {
            $callers[] = $file->getRelativePathname();
        }
        if (preg_match('/TenantContext::class\)->set\(/', $file->getContents()) === 1) {
            $callers[] = $file->getRelativePathname();
        }
    }

    expect($callers)->toBe([]);
});
