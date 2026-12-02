<?php

declare(strict_types=1);

namespace App\Modules\Registry\Console;

use App\Modules\Registry\Models\CodeCounter;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Issuance\IssuanceHold;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Q-023 safe default (Prompt 11, P10-F7): after a restore, code issuance is on hold until an operator has checked every
 * counter against external evidence (printed certificates, letters, the registry export kept outside the VPS) and
 * moved forward any counter that is behind a code already issued.
 *
 *   php artisan registries:release-issuance-hold                 list the active holds and the counters
 *   php artisan registries:release-issuance-hold <hold id> --evidence="…" [--advance=district:<id>:<next value> …]
 *
 * Counters only move forward (CodeCounter refuses anything else). Each change and the release are audited.
 */
final class ReleaseIssuanceHoldCommand extends Command
{
    protected $signature = 'registries:release-issuance-hold
        {hold? : The hold to release (omit to list the active holds)}
        {--evidence= : What the counters were checked against (at least 20 characters)}
        {--operator= : Full name of the platform operator releasing the hold (recorded with the OS account)}
        {--advance=* : scope_type:scope_id:next_value, for each counter that must move forward}';

    protected $description = 'List or release the code-issuance hold placed by a restore (Q-023), moving counters forward first';

    public function handle(AuditLogger $audit): int
    {
        $active = IssuanceHold::query()->whereNull('released_at')->orderBy('placed_at')->get();

        if ($this->argument('hold') === null) {
            $this->table(['Hold', 'Placed (UTC)', 'Reason'], $active->map(fn (IssuanceHold $h) => [$h->id, $h->placed_at->toDateTimeString(), $h->reason])->all());
            $this->table(['Scope', 'Scope ID', 'Next value'], CodeCounter::query()->orderBy('scope_type')->orderBy('scope_id')->get()
                ->map(fn (CodeCounter $c) => [$c->scope_type, $c->scope_id, $c->next_value])->all());

            return self::SUCCESS;
        }

        $hold = $active->firstWhere('id', (string) $this->argument('hold'));
        $evidence = trim((string) $this->option('evidence'));

        if ($hold === null) {
            $this->error('No active hold with this ID.');

            return self::FAILURE;
        }
        if (mb_strlen($evidence) < 20 || mb_strlen($evidence) > 1000) {
            $this->error('--evidence must say what the counters were checked against (20 to 1000 characters).');

            return self::FAILURE;
        }

        $operator = trim((string) $this->option('operator'));
        if (mb_strlen($operator) < 3 || mb_strlen($operator) > 120) {
            $this->error('--operator must name the person releasing the hold.');

            return self::FAILURE;
        }
        // Security review S11-13: the console has no signed-in user, so the named operator and the OS account are kept.
        $osUser = (string) (getenv('SUDO_USER') ?: get_current_user());
        $actor = AuditActor::system(mb_substr("Console: {$operator} (OS account {$osUser})", 0, 191));

        try {
            DB::connection('central')->transaction(function () use ($hold, $evidence, $audit, $actor) {
                foreach ((array) $this->option('advance') as $spec) {
                    if (preg_match('/^(platform|county|district):([0-9a-z]+):(\d{1,6})$/', (string) $spec, $m) !== 1) {
                        throw new LogicException("--advance must be scope_type:scope_id:next_value, not \"{$spec}\".");
                    }
                    $counter = CodeCounter::query()->where('scope_type', $m[1])->where('scope_id', $m[2])->lockForUpdate()->first()
                        ?? throw new LogicException("No counter {$m[1]}:{$m[2]}.");
                    $before = $counter->next_value;
                    if ((int) $m[3] <= $before) {
                        throw new LogicException("Counter {$m[1]}:{$m[2]} is at {$before}; it can only move forward.");
                    }
                    $counter->next_value = (int) $m[3];
                    $counter->save();
                    $audit->record('registry.counter_advanced', $counter, before: ['next_value' => $before], after: ['next_value' => (int) $m[3]],
                        reason: $evidence, actor: $actor);
                }

                $hold->forceFill(['released_at' => now('UTC'), 'released_by' => $actor->display, 'release_evidence' => $evidence])->save();
                $audit->record('registry.issuance_hold_released', $hold, reason: $evidence, actor: $actor);
            });
        } catch (LogicException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Hold {$hold->id} released.".($active->count() > 1 ? ' Other holds are still active.' : ' Code issuance is open again.'));

        return self::SUCCESS;
    }
}
