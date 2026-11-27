<?php

declare(strict_types=1);

use App\Support\Database\CentralModel;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\Finder\Finder;

// Prompt 04 task 1 (ADR 0004, TEN-01): every Eloquent model in app/Modules and app/Support extends CentralModel
// or TenantModel, so its database is decided by its class, never by a connection name at run time.
// Prompt 06 (P04-F5): there is no exception any more; identities are CentralUser and SchoolUser.

/** @return list<class-string> */
function modelClassesIn(string $dir, string $namespace): array
{
    $classes = [];
    foreach (Finder::create()->files()->name('*.php')->in($dir) as $file) {
        $class = $namespace.'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        if (class_exists($class) && is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $classes[] = $class;
        }
    }

    return $classes;
}

test('every concrete model in app/Modules and app/Support extends a base model', function () {
    $root = dirname(__DIR__, 2);
    $models = [...modelClassesIn($root.'/app/Support', 'App\Support'), ...modelClassesIn($root.'/app/Modules', 'App\Modules')];
    $wrong = array_values(array_filter($models, fn (string $class) => ! is_subclass_of($class, CentralModel::class) && ! is_subclass_of($class, TenantModel::class)));

    expect($models)->not->toBe([])->and($wrong)->toBe([]);
});

test('module code never extends Eloquent Model directly', function () {
    $root = dirname(__DIR__, 2);
    $violations = [];

    foreach (Finder::create()->files()->name('*.php')->in($root.'/app/Modules') as $file) {
        if (preg_match('/extends\s+\\\\?(Illuminate\\\\Database\\\\Eloquent\\\\)?Model\b/', $file->getContents()) === 1) {
            $violations[] = $file->getRelativePathname();
        }
    }

    expect($violations)->toBe([]);
});
