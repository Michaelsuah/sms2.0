<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 12 code review (nit): the provisioning registry actor checks tenant.provision instead of registry.manage, so it
// may be built only by the provisioning orchestration.

test('RegistryActor::provisioning( is used only in app/Modules/Onboarding/Provisioning', function () {
    $root = dirname(__DIR__, 2);
    $found = [];
    foreach (Finder::create()->files()->name('*.php')->in($root.'/app') as $file) {
        if (str_contains($file->getContents(), 'RegistryActor::provisioning(')) {
            $found[] = str_replace($root.'/', '', $file->getPathname());
        }
    }

    expect($found)->toBe(['app/Modules/Onboarding/Provisioning/ProvisionSchool.php']);
});
