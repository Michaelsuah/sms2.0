<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 04 task 3 (§10.11.4, §10.11.15, CLAUDE.md rule 5): no binary or blob columns in any migration.
// Files go through App\Support\Files\FileStore. The allow-list is empty and must stay empty without an
// AfroLandTech decision.

const P04_BINARY_ALLOW_LIST = [];

/** @return list<string> */
function binaryColumnsIn(string $source): array
{
    $found = [];
    $patterns = [
        '/->\s*(binary|blob|tinyBlob|mediumBlob|longBlob)\s*\(/i' => 'Blueprint binary/blob column',
        '/\b(VAR)?BINARY\s*\(|\b(TINY|MEDIUM|LONG)?BLOB\b/i' => 'raw SQL binary/blob type',
        '/[\'"]type[\'"]\s*=>\s*[\'"](binary|blob)[\'"]/i' => 'column type definition',
    ];
    foreach ($patterns as $pattern => $label) {
        if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches[0] as [$text, $offset]) {
                $found[] = $label.' on line '.(substr_count(substr($source, 0, $offset), "\n") + 1).": {$text}";
            }
        }
    }

    return $found;
}

test('the scan finds binary and blob columns', function (string $code) {
    expect(binaryColumnsIn($code))->not->toBe([]);
})->with([
    '$table->binary("photo");',
    '$table->longBlob("scan");',
    "DB::statement('ALTER TABLE x ADD c VARBINARY(32)');",
    "DB::statement('CREATE TABLE x (c MEDIUMBLOB)');",
    "\$table->addColumn('blob', 'c', ['type' => 'blob']);",
]);

test('the scan allows ordinary columns', function (string $code) {
    expect(binaryColumnsIn($code))->toBe([]);
})->with(['$table->char("checksum_sha256", 64);', '$table->text("binary_notes_text");', '$table->string("blobfish");']);

test('no migration or schema helper declares a binary or blob column', function () {
    $root = dirname(__DIR__, 2);
    $violations = [];

    // Module migrations and schema helpers are scanned too, wherever a module keeps them.
    $dirs = array_filter([$root.'/database/migrations', $root.'/app/Support', $root.'/app/Modules'], 'is_dir');
    $files = Finder::create()->files()->name('*.php')->in($dirs);
    foreach ($files as $file) {
        if (in_array($file->getRealPath(), P04_BINARY_ALLOW_LIST, true)) {
            continue;
        }
        foreach (binaryColumnsIn($file->getContents()) as $hit) {
            $violations[] = "{$file->getRealPath()}: {$hit}";
        }
    }

    expect(P04_BINARY_ALLOW_LIST)->toBe([])->and($violations)->toBe([]);
});
