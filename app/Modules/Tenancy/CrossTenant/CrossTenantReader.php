<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\CrossTenant;

use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Support\SecurityEvents;
use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only access handed to an allow-listed service while CrossTenantGateway has one school open (TEN-11). It reads
 * only the tables and columns the service declares, and only until the gateway call returns. It is the only code
 * whose statements the resolver lets through while a school is open for a cross-tenant service.
 */
final class CrossTenantReader
{
    /** Where clauses a constraint may add: plain comparisons on declared columns with plain values. */
    private const WHERE_TYPES = ['Basic', 'In', 'NotIn', 'Null', 'NotNull', 'between'];

    private const OPERATORS = ['=', '<>', '!=', '<', '>', '<=', '>=', 'like'];

    private bool $open = true;

    public function __construct(
        private readonly CrossTenantService $service,
        private readonly string $tenantKey,
        private readonly SecurityEvents $security,
        /** The resolver's per-call capability; private, so the service's code cannot use it (S-2). */
        private readonly Closure $mediate,
    ) {}

    /**
     * @param  list<string>  $columns
     * @param  (Closure(Builder): mixed)|null  $constrain  May add where (on declared columns, plain values only),
     *                                                     limit and offset. Nothing else.
     * @return Collection<int, \stdClass>
     */
    public function read(string $table, array $columns, ?Closure $constrain = null): Collection
    {
        if (! $this->open) {
            throw new CrossTenantAccessDenied('This cross-tenant read has ended.');
        }

        // The caller's constraint only fills a probe, which is inspected and then thrown away. The statement that
        // runs is rebuilt from the validated parts alone, so builder hooks (beforeQuery/afterQuery callbacks, a
        // swapped grammar or connection) on the probe can never run inside the mediated window (code review C-10).
        $probe = DB::connection('tenant')->table($table);

        if ($constrain !== null) {
            $constrain($probe);
        }

        if (! $this->isPlainFilter($probe, $table)) {
            $this->deny('widened_read', $table);
        }

        if (! $this->service->mayRead($table, $columns)) {
            $this->deny('undeclared_read', $table);
        }

        $query = $this->rebuild($probe, $table, $columns);

        return ($this->mediate)(fn () => $query->get());
    }

    /** @param list<string> $columns */
    private function rebuild(Builder $probe, string $table, array $columns): Builder
    {
        $query = DB::connection('tenant')->table($table)->select($columns);

        foreach ($probe->wheres as $where) {
            $boolean = $where['boolean'] === 'or' ? 'or' : 'and';
            match ($where['type']) {
                'Basic' => $query->where($where['column'], $where['operator'], $where['value'], $boolean),
                'In' => $query->whereIn($where['column'], $where['values'], $boolean),
                'NotIn' => $query->whereNotIn($where['column'], $where['values'], $boolean),
                'Null' => $query->whereNull($where['column'], $boolean),
                'NotNull' => $query->whereNotNull($where['column'], $boolean),
                'between' => $query->whereBetween($where['column'], $where['values'], $boolean, (bool) $where['not']),
                default => throw new CrossTenantAccessDenied('Unexpected filter type.'),
            };
        }

        if (is_int($probe->limit)) {
            $query->limit($probe->limit);
        }
        if (is_int($probe->offset)) {
            $query->offset($probe->offset);
        }

        return $query;
    }

    /** @internal Called by CrossTenantGateway when the call returns. */
    public function close(): void
    {
        $this->open = false;
    }

    /**
     * Allow-list, not block-list: same table, no joins, unions, groups, havings, orders, aggregates, locks, distinct,
     * raw columns or expressions; every where is a plain comparison on a declared column.
     */
    private function isPlainFilter(Builder $query, string $table): bool
    {
        if ($query->from !== $table || $query->joins !== null || $query->unions !== null || $query->groups !== null
            || $query->havings !== null || $query->orders !== null || $query->aggregate !== null || $query->lock !== null
            || $query->distinct !== false || $query->columns !== null) {
            return false;
        }

        $declared = $this->service->readable()[$table] ?? [];

        foreach ($query->wheres as $where) {
            if (! in_array($where['type'] ?? null, self::WHERE_TYPES, true)
                || ! is_string($where['column'] ?? null)
                || ! in_array($where['column'], $declared, true)
                || ! in_array($where['boolean'] ?? null, ['and', 'or'], true)
                || ($where['type'] === 'Basic' && ! in_array($where['operator'] ?? null, self::OPERATORS, true))) {
                return false;
            }

            $values = array_key_exists('values', $where) ? (array) $where['values'] : [$where['value'] ?? null];

            foreach ($values as $value) {
                if ($value instanceof Expression || $value instanceof Builder || $value instanceof Closure || is_array($value) || is_object($value)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function deny(string $what, string $table): never
    {
        $this->security->crossTenantDenied($what, ['service' => $this->service->value, 'tenant' => $this->tenantKey, 'table' => $table]);

        throw new CrossTenantAccessDenied("{$this->service->value} may read {$table} only through declared columns and plain filters.");
    }
}
