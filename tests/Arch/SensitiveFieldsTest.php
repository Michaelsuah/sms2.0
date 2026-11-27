<?php

declare(strict_types=1);

use App\Support\Encryption\SensitiveEncrypted;
use App\Support\Encryption\SensitiveEncryptedArray;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\Finder\Finder;

// Prompt 04 task 10 (§18.5, SEC-01): columns holding MFA secrets, identity documents or payment details must use
// the SensitiveEncrypted casts, and are TEXT columns in migrations (ciphertext is longer than the plain value).
// The patterns are config('alt.encryption.sensitive_column_patterns'); this test reads them from config/alt.php.

/** @return list<string> */
function sensitivePatterns(): array
{
    $config = require dirname(__DIR__, 2).'/config/alt.php';

    return $config['encryption']['sensitive_column_patterns'];
}

function isSensitiveColumn(string $column): bool
{
    foreach (sensitivePatterns() as $pattern) {
        if (preg_match($pattern, $column) === 1) {
            return true;
        }
    }

    return false;
}

/** @return list<string> */
function migrationColumnsOf(string $table): array
{
    $columns = [];
    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/database/migrations') as $file) {
        $source = $file->getContents();
        if (! str_contains($source, "'{$table}'")) {
            continue;
        }
        preg_match_all('/->\s*\w+\s*\(\s*[\'"]([a-z0-9_]+)[\'"]/', $source, $matches);
        $columns = [...$columns, ...$matches[1]];
    }

    return $columns;
}

test('the patterns cover the three §18.5 kinds and not ordinary columns', function () {
    expect(isSensitiveColumn('mfa_secret'))->toBeTrue()
        ->and(isSensitiveColumn('two_factor_recovery_codes'))->toBeTrue()
        ->and(isSensitiveColumn('identity_document_number'))->toBeTrue()
        ->and(isSensitiveColumn('payment_details'))->toBeTrue()
        ->and(isSensitiveColumn('name'))->toBeFalse()
        ->and(isSensitiveColumn('payment_method'))->toBeFalse();
});

test('every model attribute with a sensitive name uses a sensitive encrypted cast', function () {
    $root = dirname(__DIR__, 2);
    $violations = [];

    foreach (['app' => 'App', 'tests/Fixtures' => 'Tests\Fixtures'] as $dir => $namespace) {
        foreach (Finder::create()->files()->name('*.php')->in($root.'/'.$dir) as $file) {
            $class = $namespace.'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }
            /** @var Model $model */
            $model = new $class;
            // getCasts() merges the $casts property and casts(); fillable names and the columns of migrations that
            // create this model's table are checked as well, so a sensitive column with no cast at all is found.
            $casts = $model->getCasts();
            $attributes = array_merge($model->getFillable(), array_keys($casts), migrationColumnsOf($model->getTable()));

            foreach (array_unique($attributes) as $attribute) {
                if (isSensitiveColumn($attribute) && ! in_array($casts[$attribute] ?? null, [SensitiveEncrypted::class, SensitiveEncryptedArray::class], true)) {
                    $violations[] = "{$class}::{$attribute}";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});

test('sensitive columns in migrations are TEXT, never short strings', function () {
    $violations = [];
    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2).'/database/migrations') as $file) {
        preg_match_all('/->\s*(\w+)\s*\(\s*[\'"]([a-z0-9_]+)[\'"]/', $file->getContents(), $matches, PREG_SET_ORDER);
        foreach ($matches as [, $type, $column]) {
            if (isSensitiveColumn($column) && ! in_array($type, ['text', 'mediumText', 'longText'], true)) {
                $violations[] = "{$file->getFilename()}: {$column} is {$type}";
            }
        }
    }

    expect($violations)->toBe([]);
});
