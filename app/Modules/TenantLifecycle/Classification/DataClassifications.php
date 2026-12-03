<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Classification;

use App\Modules\TenantLifecycle\Models\DataClassificationRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The §9.10.4 classification registry (OFF-04). Source: config/data_classification.php, which every module prompt
 * extends (tests/Arch/DataClassificationTest.php). sync() copies it into the central data_classifications table for
 * screens and reports; the deletion job always reads the code registry.
 */
final class DataClassifications
{
    /** @return array<string, array{category: int, module: string, description: string, academic_record?: bool, retention_verified?: bool}> */
    public function all(): array
    {
        return (array) config('data_classification');
    }

    /** @return array{category: int, module: string, description: string, academic_record?: bool}|null */
    public function forTable(string $table): ?array
    {
        return $this->all()['table:'.$table] ?? null;
    }

    /** @return array<string, array{category: int, module: string, description: string, academic_record?: bool, path?: string}> */
    public function fileClasses(): array
    {
        return array_filter($this->all(), fn (string $k) => str_starts_with($k, 'files:'), ARRAY_FILTER_USE_KEY);
    }

    /** True while legal review has not set the retention periods (EV-01, EV-24): Category 2 and academic records stay. */
    public function retentionGateOpen(): bool
    {
        $closed = (array) config('alt.features.closed_external_gates');

        return array_diff((array) config('alt.lifecycle.deletion_gates'), $closed) !== [];
    }

    /**
     * Deletion of academic records is blocked while EV-01 is open (§9.10.6 row 1). Fails closed (architecture review
     * A-10): blocked in every environment except the explicitly non-production local and testing ones, so a wrong
     * environment name can never allow it.
     */
    public function academicDeletionBlocked(): bool
    {
        return $this->retentionGateOpen() && ! app()->environment(['local', 'testing']);
    }

    /**
     * What happens to each object at deletion: purged (verified Category 1), retained (Category 2 / 3),
     * retained_unverified (Category 1 whose legal retention is not verified yet, Q-134) or retained_gate (academic
     * record while EV-01 is open).
     */
    public function treatment(string $object): string
    {
        $entry = $this->all()[$object] ?? null;
        if ($entry === null) {
            return 'unclassified';
        }
        if ($entry['category'] !== 1) {
            return 'retained';
        }
        // Q-134 (AfroLandTech, 3 December 2026): never delete records whose legal retention is unverified.
        if (($entry['retention_verified'] ?? false) !== true) {
            return 'retained_unverified';
        }

        return ($entry['academic_record'] ?? false) && $this->academicDeletionBlocked() ? 'retained_gate' : 'purged';
    }

    /**
     * The summary shown to the approvers (§9.10.8).
     *
     * @return array{categories: array<int, list<string>>, academic_blocked: bool, gate_open: bool, retained_gate: list<string>, retained_unverified: list<string>, purged: list<string>}
     */
    public function summary(): array
    {
        $categories = [1 => [], 2 => [], 3 => []];
        $gated = [];
        $unverified = [];
        $purged = [];
        foreach ($this->all() as $object => $entry) {
            $categories[$entry['category']][] = $object;
            match ($this->treatment($object)) {
                'retained_gate' => $gated[] = $object,
                'retained_unverified' => $unverified[] = $object,
                'purged' => $purged[] = $object,
                default => null,
            };
        }

        return ['categories' => $categories, 'academic_blocked' => $this->academicDeletionBlocked(), 'gate_open' => $this->retentionGateOpen(),
            'retained_gate' => $gated, 'retained_unverified' => $unverified, 'purged' => $purged];
    }

    public function sync(): int
    {
        $now = CarbonImmutable::now('UTC');

        return DB::connection('central')->transaction(function () use ($now) {
            DataClassificationRecord::query()->whereNotIn('object', array_keys($this->all()))->delete();
            foreach ($this->all() as $object => $entry) {
                DataClassificationRecord::query()->updateOrCreate(['object' => $object], [
                    'kind' => strstr($object, ':', true), 'category' => $entry['category'], 'academic_record' => (bool) ($entry['academic_record'] ?? false),
                    'retention_verified' => (bool) ($entry['retention_verified'] ?? false),
                    'module' => $entry['module'], 'description' => $entry['description'], 'synced_at' => $now,
                ]);
            }

            return count($this->all());
        });
    }
}
