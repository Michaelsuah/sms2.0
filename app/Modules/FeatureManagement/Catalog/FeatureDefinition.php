<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

/**
 * One entry of the code-defined feature catalog (§8.7.1). The catalog sync writes it to the central `features` table;
 * release status and admin-added dependencies are then managed in the platform UI (§8.7.2).
 */
final readonly class FeatureDefinition
{
    /**
     * @param  list<string>  $dependsOn  Catalog dependencies from §21, §21.1 and §29.A (never removable in the UI)
     * @param  list<string>  $jobs  Background work the feature runs (§8.7.1 "background jobs it runs")
     */
    public function __construct(
        public string $key,
        public string $name,
        public FeatureLevel $level,
        public ?string $parent,
        public ActivationClass $class,
        public string $domain,
        public string $description,
        public string $sections,
        public array $dependsOn,
        public bool $deactivatable,
        public ReleaseStatus $initialRelease,
        public ?string $productionGate,
        public array $jobs,
    ) {}

    public function isBase(): bool
    {
        return $this->class === ActivationClass::Base;
    }
}
