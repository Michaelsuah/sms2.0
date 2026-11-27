<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Geo;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Base class of every governance repository (§16.4, AUZ-04). A repository is constructed for one scope and every
 * query it runs goes through scoped(), which applies ->withinGeoScope(). tests/Arch/GovernanceGeoScopeTest.php
 * requires every class under a Governance namespace, and every subclass, to call withinGeoScope or scoped().
 */
abstract class GeoScopedRepository
{
    public function __construct(protected readonly GeoScope $scope) {}

    /** Column of each level in this repository's main table, e.g. ['school' => 'tenant_id', 'district' => 'district_code']. */
    abstract protected function geoColumns(): array;

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    protected function scoped(Builder $query): Builder
    {
        return $query->withinGeoScope($this->scope, $this->geoColumns());
    }
}
