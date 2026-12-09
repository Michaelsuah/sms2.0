<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Livewire\RequiresRecentConfirmation;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\LearnerIdentity\Changes\IdentityChanges;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Models\IdentityCorrection;
use App\Modules\LearnerIdentity\Models\IdentityMergeEvent;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Models\Learner;
use App\Modules\LearnerIdentity\Service\IdentityAuthority;
use App\Modules\Registry\Models\School;
use App\Modules\Students\Actions\StudentRefused;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The Learner Identity Reviewer's screen (§16.1.1, §10.2.2 C and G, D-60 row 3; LID-02, LID-04). Platform domain only.
 *  - Possible duplicates raised at registration, and school requests: dismiss (learner_identity.review) or propose a
 *    merge or correction (learner_identity.manage: the maker).
 *  - Changes waiting for approval: approve or reject (a SECOND holder of learner_identity.manage: the checker; the
 *    proposer sees no approve button and the server refuses self-approval). Approving re-confirms the person (Q-078).
 *  - Recent merges: propose an unmerge (also two-person).
 * Reviewers see registry data only (names, date of birth, registrations): never a school's records.
 */
#[Layout('platform-admin::layout')]
#[Title('Learner identity')]
final class IdentityReviewPage extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;
    use RequiresRecentConfirmation;

    public ?string $notice = null;

    public string $reason = '';

    public string $evidence = '';

    /** Survivor choice per review item / request id: 'learner' or 'candidate'. */
    public array $survivor = [];

    protected function featureKey(): string
    {
        return IdentityAuthority::FEATURE;
    }

    protected function authorizeComponent(): bool
    {
        return app(IdentityAuthority::class)->allows(auth('platform')->user(), IdentityAuthority::REVIEW);
    }

    public function dismissItem(string $id, IdentityChanges $changes): void
    {
        $item = IdentityReviewItem::query()->findOrFail($id);
        $this->attempt(fn () => $changes->dismissReview($this->user(), $item, $this->reason), 'Marked as two different learners.');
    }

    public function proposeFromItem(string $id, IdentityChanges $changes): void
    {
        $item = IdentityReviewItem::query()->with(['learner', 'candidate'])->findOrFail($id);
        [$keep, $merge] = ($this->survivor[$id] ?? 'candidate') === 'learner' ? [$item->learner, $item->candidate] : [$item->candidate, $item->learner];
        $this->attempt(fn () => $changes->proposeMerge($this->user(), $keep->learner_id, $merge->learner_id, $this->reason, $this->evidence, $item),
            'The merge is proposed. A second person must approve it.');
    }

    public function dismissRequest(string $id, IdentityChanges $changes): void
    {
        $request = IdentityCorrection::query()->findOrFail($id);
        $this->attempt(fn () => $changes->dismissRequest($this->user(), $request, $this->reason), 'The request is closed.');
    }

    public function proposeRequest(string $id, IdentityChanges $changes): void
    {
        $request = IdentityCorrection::query()->with(['learner', 'other'])->findOrFail($id);
        $this->attempt(function () use ($changes, $request) {
            if ($request->kind === IdentityCorrection::CORRECTION) {
                $changes->proposeCorrection($this->user(), $request);

                return;
            }
            if ($request->other === null) {
                throw new LearnerIdentityRefused('The school did not give a Learner ID that exists. Find the other identity in the review list instead.');
            }
            [$keep, $merge] = ($this->survivor[$request->id] ?? 'other') === 'learner' ? [$request->learner, $request->other] : [$request->other, $request->learner];
            $changes->proposeMerge($this->user(), $keep->learner_id, $merge->learner_id, $this->reason !== '' ? $this->reason : $request->reason,
                $this->evidence !== '' ? $this->evidence : $request->evidence, null, $request);
        }, 'The change is proposed. A second person must approve it.');
    }

    public function proposeUnmerge(string $eventId, IdentityChanges $changes): void
    {
        $event = IdentityMergeEvent::query()->findOrFail($eventId);
        $this->attempt(fn () => $changes->proposeUnmerge($this->user(), $event, $this->reason, $this->evidence), 'The unmerge is proposed. A second person must approve it.');
    }

    public function approve(string $id, IdentityChanges $changes): void
    {
        if (! $this->recentlyConfirmed(AuthGuard::Platform)) {
            return;
        }
        $change = IdentityCorrection::query()->findOrFail($id);
        $this->attempt(fn () => $changes->approve($this->user(), $change, $this->reason), 'Approved and done.');
    }

    public function reject(string $id, IdentityChanges $changes): void
    {
        $change = IdentityCorrection::query()->findOrFail($id);
        $this->attempt(fn () => $changes->reject($this->user(), $change, $this->reason), 'Not approved. Nothing changed.');
    }

    public function withdraw(string $id, IdentityChanges $changes): void
    {
        $change = IdentityCorrection::query()->findOrFail($id);
        $this->attempt(fn () => $changes->withdraw($this->user(), $change, $this->reason), 'Withdrawn. Nothing changed.');
    }

    public function render(): View
    {
        $authority = app(IdentityAuthority::class);
        // A change whose approval expired leaves the list and frees the identities (review C16-2).
        foreach (IdentityCorrection::query()->where('status', IdentityCorrection::PROPOSED)->limit(50)->get() as $open) {
            app(IdentityChanges::class)->sync($open);
        }
        $items = IdentityReviewItem::query()->with(['learner.registrations', 'learner.variations', 'candidate.registrations', 'candidate.variations'])
            ->where('status', IdentityReviewItem::OPEN)->orderBy('created_at')->limit(50)->get();
        $requests = IdentityCorrection::query()->with(['learner.registrations', 'other.registrations'])->where('status', IdentityCorrection::REQUESTED)->orderBy('created_at')->limit(50)->get();
        $proposed = IdentityCorrection::query()->with(['learner', 'other'])->where('status', IdentityCorrection::PROPOSED)->orderBy('created_at')->limit(50)->get();
        $merges = IdentityMergeEvent::query()->where('kind', 'merge')->whereNotIn('id', IdentityMergeEvent::query()->whereNotNull('reverses_event_id')->select('reverses_event_id'))
            ->orderByDesc('occurred_at')->limit(20)->get();
        $codes = collect([$items, $requests])->flatten()->flatMap(fn ($row) => collect([$row->learner, $row->candidate ?? $row->other ?? null])->filter()
            ->flatMap(fn (Learner $l) => $l->registrations->pluck('school_code')))->unique()->values();

        // Platform staff reading minors' full identities is a sensitive read (§18.5; review S16-9): one audit record per
        // render, with the identity ids shown (ids only, never names).
        $shown = collect([$items, $requests, $proposed])->flatten()->flatMap(fn ($row) => [$row->learner_id ?? null, $row->candidate_learner_id ?? null, $row->other_learner_id ?? null])
            ->merge($merges->flatMap(fn (IdentityMergeEvent $e) => [$e->survivor_learner_id, $e->merged_learner_id]))->filter()->unique()->values()->all();
        if ($shown !== []) {
            app(AuditLogger::class)->record('learner_identity.review_viewed', after: ['learners' => $shown], domain: AuditDomain::Platform,
                actor: AuditActor::fromUser($this->user()), sensitiveRead: true);
        }

        return view('learner-identity::review', [
            'items' => $items, 'requests' => $requests, 'proposed' => $proposed, 'merges' => $merges,
            'learnersById' => Learner::query()->whereIn('id', $merges->flatMap(fn (IdentityMergeEvent $e) => [$e->survivor_learner_id, $e->merged_learner_id]))->get()->keyBy('id'),
            'schools' => School::query()->whereIn('code', $codes)->pluck('name', 'code')->all(),
            'canManage' => $authority->allows($this->user(), IdentityAuthority::MANAGE) && $this->featureIsWritable(),
            'writable' => $this->featureIsWritable(),
            'me' => $this->user()->identityId(),
        ]);
    }

    private function user(): CentralUser
    {
        $user = auth('platform')->user();
        abort_unless($user instanceof CentralUser, 403);

        return $user;
    }

    private function attempt(callable $work, string $success): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        try {
            $work();
        } catch (StudentRefused $e) {
            foreach ($e->errors as $field => $message) {
                $this->addError($field, $message);
            }
            $this->addError('form', $e->getMessage());

            return;
        } catch (LearnerIdentityRefused|AuthorizationException|\InvalidArgumentException|\LogicException $e) {
            $this->addError('form', $e->getMessage() !== '' ? $e->getMessage() : 'You are not permitted to do this.');

            return;
        }
        $this->reset(['reason', 'evidence']);
        $this->notice = $success;
        $this->dispatch('alt-toast', type: 'success', message: $success);
    }
}
