<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use Symfony\Component\Finder\Finder;

// Prompt 08 security review SEC8-S3 (§33.1 "born feature-gated"): a Livewire request re-runs only the page's view
// check, so every public action of a feature-gated component must refuse writes in Read-only itself:
// requireWritable(), or attempt() of the platform screens (which calls it). Lifecycle hooks are exempt, and so is the
// lazy-loading placeholder() (Prompt 09): it only returns the loading skeleton and runs after the mount/hydrate checks.

test('every public action of a FeatureGatedComponent checks writability first', function () {
    $root = dirname(__DIR__, 2);
    $missing = [];
    $checked = 0;

    foreach (['app/Modules' => 'App\Modules', 'tests/Fixtures' => 'Tests\Fixtures'] as $dir => $namespace) {
        foreach (Finder::create()->files()->name('*.php')->in($root.'/'.$dir) as $file) {
            $class = $namespace.'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class) || (new ReflectionClass($class))->isAbstract() || ! in_array(FeatureGatedComponent::class, class_uses_recursive($class), true)) {
                continue;
            }

            // Prompt 12: methods that come from Livewire's own traits (WithFileUploads, WithPagination) are framework
            // mechanics: they only move a temporary upload or change the page shown. The component action that stores
            // anything still has to check writability, and every method the module itself writes is still checked.
            $framework = [];
            foreach (class_uses_recursive($class) as $trait) {
                if (str_starts_with($trait, 'Livewire\\')) {
                    $framework = [...$framework, ...get_class_methods($trait)];
                }
            }

            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $name = $method->getName();
                if ($method->getDeclaringClass()->getName() !== $class || $method->isStatic() || in_array($name, $framework, true)
                    || preg_match('/^(render|mount|boot|hydrate|dehydrate|updating|updated|rendering|rendered|exception|placeholder$)/', $name) === 1) {
                    continue;
                }

                $lines = file((string) $method->getFileName());
                $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
                $checked++;
                if (! str_contains($body, 'requireWritable(') && ! str_contains($body, '$this->attempt(')) {
                    $missing[] = $class.'::'.$name;
                }
            }
        }
    }

    expect($checked)->toBeGreaterThan(10)->and($missing)->toBe([]);
});
