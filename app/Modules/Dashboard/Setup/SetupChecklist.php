<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Setup;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Dashboard\Models\SetupChecklistItem;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * The school's guided-setup checklist (§30.3, Prompt 09 task 5). Runs inside the resolved school only (tenant model):
 * a school can never read or change another school's checklist (TEN-03). Reading never writes; an item without a
 * stored row counts as not done, so a school created before this prompt still sees the whole list.
 */
final class SetupChecklist
{
    public function __construct(private readonly Permissions $permissions, private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    /** Creates the missing rows (provisioning hook, idempotent). */
    public function seed(): void
    {
        $now = CarbonImmutable::now('UTC');
        $rows = [];
        foreach (SetupItems::all() as $position => $item) {
            $rows[] = ['id' => (string) str()->ulid(), 'key' => $item->key, 'position' => $position + 1, 'status' => SetupChecklistItem::PENDING,
                'created_at' => $now, 'updated_at' => $now];
        }

        SetupChecklistItem::query()->insertOrIgnore($rows);
    }

    /**
     * The steps for this person, with their status and the "do this next" link when they may do the step and its
     * screen exists.
     *
     * @return list<array{key: string, title: string, description: string, done: bool, url: string|null, availableLater: bool, canAct: bool}>
     */
    public function stepsFor(Identity $user): array
    {
        $stored = SetupChecklistItem::query()->get()->keyBy('key');
        $steps = [];

        foreach (SetupItems::all() as $item) {
            $row = $stored->get($item->key);
            $canAct = $this->permissions->has($user, $item->permission);
            $routeReady = $item->route !== null && Route::has($item->route);
            $steps[] = [
                'key' => $item->key,
                'title' => $item->title,
                'description' => $item->description,
                'done' => $row instanceof SetupChecklistItem && $row->status === SetupChecklistItem::DONE,
                'url' => $canAct && $routeReady ? route((string) $item->route) : null,
                'availableLater' => ! $routeReady,
                'canAct' => $canAct,
            ];
        }

        return $steps;
    }

    /** @return array{done: int, total: int, percent: int} */
    public function progress(): array
    {
        $total = count(SetupItems::all());
        $done = SetupChecklistItem::query()->whereIn('key', array_map(fn (SetupItem $i) => $i->key, SetupItems::all()))
            ->where('status', SetupChecklistItem::DONE)->count();

        return ['done' => $done, 'total' => $total, 'percent' => $total === 0 ? 0 : intdiv($done * 100, $total)];
    }

    /** Marks a step done. Called by the module that did the work (Prompts 12–23); audited. */
    public function complete(string $key, Identity $actor): void
    {
        $this->set($key, SetupChecklistItem::DONE, $actor);
    }

    /** Marks a step not done again (for example when the data it needed was removed); audited. */
    public function reopen(string $key, Identity $actor): void
    {
        $this->set($key, SetupChecklistItem::PENDING, $actor);
    }

    private function set(string $key, string $status, Identity $actor): void
    {
        // Only a staff member of the school being changed (security review SEC9-04): never a central identity, a
        // student or parent, or a person of another school, whose reference would end up in this school's audit.
        if (! $actor instanceof SchoolUser || $actor->authGuard() !== AuthGuard::School || $actor->isSuspended()
            || $actor->schoolTenantId() === null || $actor->schoolTenantId() !== $this->context->tenantId()) {
            throw new AuthorizationException('Only a staff member of this school can change its setup steps.');
        }

        $item = SetupItems::find($key) ?? throw new InvalidArgumentException("Unknown setup step [{$key}].");
        $position = array_search($item, SetupItems::all(), false);

        $row = SetupChecklistItem::query()->firstOrNew(['key' => $key], ['position' => (int) $position + 1, 'status' => SetupChecklistItem::PENDING]);
        $before = $row->exists ? $row->status : SetupChecklistItem::PENDING;
        if ($row->exists && $before === $status) {
            return;
        }

        $done = $status === SetupChecklistItem::DONE;
        $row->fill([
            'status' => $status,
            'completed_at' => $done ? CarbonImmutable::now('UTC') : null,
            'completed_by_ref' => $done ? $actor->opaqueRef() : null,
        ])->save();

        $this->audit->record('setup.step_'.($done ? 'completed' : 'reopened'), AuditSubject::of('setup_checklist_item', $key),
            before: ['status' => $before], after: ['status' => $status], domain: AuditDomain::School);
    }
}
