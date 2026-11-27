<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\CrossTenant;

use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Support\SecurityEvents;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only access handed to an allow-listed service while CrossTenantGateway has one school open. It reads only
 * the tables and columns the service declares, and only until the gateway call returns.
 */
final class CrossTenantReader
{
    private bool $open = true;

    public function __construct(
        private readonly CrossTenantService $service,
        private readonly string $tenantKey,
        private readonly SecurityEvents $security,
    ) {}

    /**
     * @param  list<string>  $columns
     * @param  (Closure(Builder): mixed)|null  $constrain  Adds where/limit clauses. Never select or join.
     * @return Collection<int, \stdClass>
     */
    public function read(string $table, array $columns, ?Closure $constrain = null): Collection
    {
        if (! $this->open) {
            throw new CrossTenantAccessDenied('This cross-tenant read has ended.');
        }

        if (! $this->service->mayRead($table, $columns)) {
            $this->security->crossTenantDenied('undeclared_read', ['service' => $this->service->value, 'tenant' => $this->tenantKey, 'table' => $table]);

            throw new CrossTenantAccessDenied("{$this->service->value} has not declared {$table} with these columns.");
        }

        $query = DB::connection('tenant')->table($table);

        if ($constrain !== null) {
            $constrain($query);
        }

        // A constraint may filter and limit only: it cannot change the table, join, union or reach another table
        // through a subquery. The column list is re-applied afterwards so it cannot be widened either.
        $subqueries = array_filter($query->wheres, fn (array $where) => isset($where['query']) || in_array($where['type'], ['Exists', 'NotExists', 'InSub', 'NotInSub', 'Sub', 'Raw'], true));

        if ($query->from !== $table || $query->joins !== null || $query->unions !== null || $subqueries !== []) {
            $this->security->crossTenantDenied('widened_read', ['service' => $this->service->value, 'tenant' => $this->tenantKey, 'table' => $table]);

            throw new CrossTenantAccessDenied('A cross-tenant read may only filter the declared table.');
        }

        $query->columns = null;

        return $query->select($columns)->get();
    }

    /** @internal Called by CrossTenantGateway when the call returns. */
    public function close(): void
    {
        $this->open = false;
    }
}
