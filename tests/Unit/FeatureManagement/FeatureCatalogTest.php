<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Catalog\ActivationClass;
use App\Modules\FeatureManagement\Catalog\CatalogDocument;
use App\Modules\FeatureManagement\Catalog\FeatureCatalog;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\FeatureManagement\Runtime\FeatureState;

// FEA-01, FEA-06 (§8.7.1, §29.A): the code catalog is valid and its document is current.

test('the code catalog is valid: parents, dependencies, no cycles, base never on central, P only on P, every permission key known', function () {
    FeatureCatalogSync::validate();

    expect(count(FeatureCatalog::all()))->toBeGreaterThanOrEqual(80);
});

test('base and platform entries are never deactivatable; only centrally activated ones are', function () {
    foreach (FeatureCatalog::all() as $d) {
        expect($d->deactivatable)->toBe($d->class === ActivationClass::Central && ! FeatureCatalog::isFixed($d->key));
    }
});

test('docs/modules/feature-management.md contains the current catalog table', function () {
    $document = (string) file_get_contents(dirname(__DIR__, 3).'/'.CatalogDocument::PATH);

    expect(CatalogDocument::extract($document))->toBe(CatalogDocument::render(), 'Run: php artisan features:catalog-doc');
});

test('states combine to the most restrictive; Scheduled counts as not yet active', function () {
    expect(FeatureState::mostRestrictive(FeatureState::Active, FeatureState::ReadOnly))->toBe(FeatureState::ReadOnly)
        ->and(FeatureState::mostRestrictive(FeatureState::Active, FeatureState::Scheduled))->toBe(FeatureState::Inactive)
        ->and(FeatureState::ReadOnly->permits(FeatureAction::View))->toBeTrue()
        ->and(FeatureState::ReadOnly->permits(FeatureAction::Print))->toBeTrue()
        ->and(FeatureState::ReadOnly->permits(FeatureAction::Export))->toBeTrue()
        ->and(FeatureState::ReadOnly->permits(FeatureAction::Write))->toBeFalse()
        ->and(FeatureState::Inactive->permits(FeatureAction::View))->toBeFalse()
        ->and(FeatureState::Inactive->permits(FeatureAction::ArchiveExport))->toBeTrue()
        ->and(FeatureState::Scheduled->permits(FeatureAction::View))->toBeFalse()
        // Unknown action names are treated as a new transaction (fail closed).
        ->and(FeatureAction::fromName('delete-everything'))->toBe(FeatureAction::Write)
        ->and(FeatureAction::fromName('read'))->toBe(FeatureAction::View);
});

test('only Pilot and Generally available count as released (§8.7.3)', function () {
    expect(array_map(fn ($s) => $s->isReleased(), ReleaseStatus::cases()))->toBe([false, true, true, false]);
});
