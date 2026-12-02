<?php

declare(strict_types=1);

namespace App\Modules\Registry\Codes;

use App\Modules\Registry\Models\CodeCounter;
use App\Support\Issuance\IssuanceGuard;
use App\Support\Issuance\IssuanceOnHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Issues the next sequence number of one parent (§8.5): the counter row is locked with SELECT … FOR UPDATE inside
 * the caller's transaction, so two administrators creating records at the same time never receive the same number.
 * The number is never derived from a count of records. A refused number (over the limit) leaves the counter as it
 * was; an issued number is never reused, even if the record is later deactivated.
 *
 * Scopes: platform/"counties" (county codes), county/<county id> (district sequence), district/<district id>
 * (school sequence).
 */
final class CodeAllocator
{
    public function next(string $scopeType, string $scopeId, string $limitMessage): int
    {
        $connection = DB::connection('central');

        if ($connection->transactionLevel() === 0) {
            throw new LogicException('Codes are allocated only inside a transaction (§8.5 locked transaction).');
        }

        // Prompt 11, Q-023: after a restore the counters may be behind codes already issued; nothing is issued until an
        // operator has checked them and released the hold.
        try {
            app(IssuanceGuard::class)->assertOpen();
        } catch (IssuanceOnHold $e) {
            throw new RegistryRefused($e->getMessage());
        }

        $lock = fn () => CodeCounter::query()->where('scope_type', $scopeType)->where('scope_id', $scopeId)->lockForUpdate()->first();

        // The row normally exists (created with its parent). Only a missing one is inserted (insertOrIgnore keeps that
        // safe under concurrency); inserting on every call would take shared locks that deadlock with FOR UPDATE.
        $counter = $lock();
        if ($counter === null) {
            $connection->table('code_counters')->insertOrIgnore([
                'id' => (string) Str::ulid(), 'scope_type' => $scopeType, 'scope_id' => $scopeId,
                'next_value' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $counter = $lock() ?? throw new LogicException('The code counter could not be created.');
        }
        $value = $counter->next_value;

        if ($value > CodeLimits::max($scopeType)) {
            throw new RegistryRefused($limitMessage);
        }

        $counter->next_value = $value + 1;
        $counter->save();

        return $value;
    }

    /** The number the next record of this parent would receive (read-only; for screens and limit warnings). */
    public function peek(string $scopeType, string $scopeId): int
    {
        $value = CodeCounter::query()->where('scope_type', $scopeType)->where('scope_id', $scopeId)->value('next_value');

        return is_numeric($value) ? (int) $value : 1;
    }
}
