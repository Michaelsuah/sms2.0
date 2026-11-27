<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Geo;

use App\Modules\Identity\Models\CentralUser;
use App\Support\Reporting\ReportContext;
use App\Support\Reporting\ReportLevel;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;

/**
 * A governance user's geographic scope, from their ACTIVE assignments (§8.6.4, §16.4, AUZ-04).
 *
 * "Every governance query includes the user's active assignments as a mandatory filter applied on the server" (§16.4).
 * Apply it with the query macro ->withinGeoScope($scope, [...columns]) (registered by AuthorizationServiceProvider);
 * governance repositories extend GeoScopedRepository, and tests/Arch/GovernanceGeoScopeTest.php fails for any that
 * does not call it. Fail closed: no active assignment, or an assignment level whose column the query does not map,
 * returns no rows. National scope adds no filter. Scope is read at request time, so reassignment takes effect at once.
 */
final readonly class GeoScope
{
    /** @param list<GeoAssignment> $assignments active assignments only */
    private function __construct(public array $assignments) {}

    public static function for(CentralUser $user, ?CarbonImmutable $on = null): self
    {
        if ($user->domain !== 'governance' || $user->isSuspended()) {
            return new self([]);
        }

        $on ??= CarbonImmutable::now('UTC');
        $active = array_values(array_filter(app(GeoAssignmentSource::class)->assignmentsOf($user), fn (GeoAssignment $a) => $a->activeOn($on)));

        return new self($active);
    }

    /** @param list<GeoAssignment> $assignments */
    public static function of(array $assignments, ?CarbonImmutable $on = null): self
    {
        $on ??= CarbonImmutable::now('UTC');

        return new self(array_values(array_filter($assignments, fn (GeoAssignment $a) => $a->activeOn($on))));
    }

    public function isEmpty(): bool
    {
        return $this->assignments === [];
    }

    public function isNational(): bool
    {
        foreach ($this->assignments as $assignment) {
            if ($assignment->level === GeoLevel::National) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function refs(GeoLevel $level): array
    {
        return array_values(array_unique(array_map(fn (GeoAssignment $a) => (string) $a->ref,
            array_filter($this->assignments, fn (GeoAssignment $a) => $a->level === $level))));
    }

    /**
     * Adds the mandatory scope filter. $columns maps each level the table can be filtered by to its column, e.g.
     * ['school' => 'tenant_id', 'district' => 'district_code', 'county' => 'county_code'].
     *
     * @template TBuilder of BuilderContract
     *
     * @param  TBuilder  $query
     * @param  array<string, string>  $columns
     * @return TBuilder
     */
    public function apply(BuilderContract $query, array $columns): BuilderContract
    {
        if ($this->isNational()) {
            return $query;
        }

        $clauses = [];

        foreach ([GeoLevel::School, GeoLevel::District, GeoLevel::County] as $level) {
            $refs = $this->refs($level);
            $column = $columns[$level->value] ?? null;

            if ($refs !== [] && is_string($column) && $column !== '') {
                $clauses[] = [$column, $refs];
            }
        }

        if ($clauses === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($clauses) {
            foreach ($clauses as [$column, $refs]) {
                $q->orWhereIn($column, $refs);
            }
        });
    }

    /** The scope as printed in an export header (§16.4 "Exports carry the scope in their header"). */
    public function label(): string
    {
        if ($this->isEmpty()) {
            return 'No active assignment';
        }

        return implode('; ', array_map(fn (GeoAssignment $a) => $a->label(), $this->assignments));
    }

    /**
     * The header of a governance export (§16.4, RPT-13): above school level, with this scope. The export itself goes
     * through ReportOutput, which audits it and (from Prompt 34) applies small-count suppression.
     */
    public function exportContext(string $generatedBy, string $completeness): ReportContext
    {
        return new ReportContext($generatedBy, 'Governance scope: '.$this->label(), $completeness, ReportLevel::AboveSchool);
    }
}
