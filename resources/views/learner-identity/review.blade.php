<div>
    <x-alt.page-header title="Learner identity" description="Possible duplicate learners and correction requests. Similar names or birthdays are never enough: merge only on real evidence. Every change needs a second person to approve it, and a merge can be undone." />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    @if ($writable)
        <x-alt.card title="Your reason and evidence" class="mb-6">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-alt.field.textarea name="reason" label="Reason" wire:model="reason" rows="2" help="Needed for every decision." />
                <x-alt.field.textarea name="evidence" label="Evidence" wire:model="evidence" rows="2" help="Needed to propose a change: which document, who checked it." />
            </div>
        </x-alt.card>
    @endif

    <section class="mb-8" aria-labelledby="h-proposed">
        <h2 id="h-proposed" class="mb-3 text-lg font-semibold">Waiting for a second approval ({{ $proposed->count() }})</h2>
        @forelse ($proposed as $c)
            <x-alt.card :title="['merge' => 'Merge', 'unmerge' => 'Undo a merge', 'correction' => 'Correction'][$c->kind]" class="mb-3" data-proposed="{{ $c->kind }}">
                <p class="text-sm">
                    @if ($c->kind === 'correction')
                        {{ $c->learner?->learner_id }}: {{ collect($c->after)->map(fn ($v, $k) => str_replace('_', ' ', $k).' → '.($v ?? 'empty'))->implode('; ') }}
                    @else
                        Keep {{ $c->learner?->learner_id }}, {{ $c->kind === 'merge' ? 'merge' : 'restore' }} {{ $c->other?->learner_id }}
                    @endif
                </p>
                <p class="text-sm text-ink-muted">Reason: {{ $c->reason }} · Evidence: {{ $c->evidence }}</p>
                @if ($canManage)
                    @if ($c->proposed_by === $me)
                        <p class="mt-2 text-sm text-ink-muted">You proposed this, so someone else must approve it.</p>
                        <div class="mt-3">
                            <x-alt.button variant="secondary" icon="x" wire:click="withdraw('{{ $c->id }}')" data-withdraw-change>Withdraw</x-alt.button>
                        </div>
                    @else
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-alt.confirm action="approve" :args="[$c->id]" title="Approve this change?" text="It is applied at once. Both values are kept in the history, and a merge can be undone." confirm-text="Yes, approve" icon="check">Approve</x-alt.confirm>
                            <x-alt.button variant="secondary" icon="x" wire:click="reject('{{ $c->id }}')">Do not approve</x-alt.button>
                        </div>
                    @endif
                @endif
            </x-alt.card>
        @empty
            <p class="text-sm">Nothing is waiting.</p>
        @endforelse
    </section>

    <section class="mb-8" aria-labelledby="h-items">
        <h2 id="h-items" class="mb-3 text-lg font-semibold">Possible duplicates ({{ $items->count() }})</h2>
        @forelse ($items as $item)
            <x-alt.card title="Registered as new while similar to an existing learner" class="mb-3" data-review-item>
                <div class="grid gap-3 md:grid-cols-2">
                    @include('learner-identity::partials.learner', ['learner' => $item->learner])
                    @include('learner-identity::partials.learner', ['learner' => $item->candidate])
                </div>
                <p class="mt-2 text-sm text-ink-muted">Found by: {{ collect($item->reasons)->map(fn ($r) => \App\Modules\LearnerIdentity\Matching\MatchReason::tryFrom($r)?->label() ?? $r)->implode('; ') }}</p>
                @if ($writable)
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <x-alt.button variant="secondary" wire:click="dismissItem('{{ $item->id }}')">Two different learners</x-alt.button>
                        @if ($canManage)
                            <x-alt.field.select name="survivor.{{ $item->id }}" label="Keep which Learner ID?" :placeholder="null"
                                :options="['candidate' => $item->candidate->learner_id.' (older)', 'learner' => $item->learner->learner_id]" wire:model="survivor.{{ $item->id }}" />
                            <x-alt.button wire:click="proposeFromItem('{{ $item->id }}')">Propose merge</x-alt.button>
                        @endif
                    </div>
                @endif
            </x-alt.card>
        @empty
            <p class="text-sm">No possible duplicates to review.</p>
        @endforelse
    </section>

    <section class="mb-8" aria-labelledby="h-requests">
        <h2 id="h-requests" class="mb-3 text-lg font-semibold">Requests from schools ({{ $requests->count() }})</h2>
        @forelse ($requests as $r)
            <x-alt.card :title="$r->kind === 'correction' ? 'Correction requested' : 'Possible duplicate reported'" class="mb-3" data-school-request="{{ $r->kind }}">
                <div class="grid gap-3 md:grid-cols-2">
                    @include('learner-identity::partials.learner', ['learner' => $r->learner])
                    @if ($r->other)@include('learner-identity::partials.learner', ['learner' => $r->other])@endif
                </div>
                @if ($r->kind === 'correction')<p class="mt-2 text-sm">Asked: {{ collect($r->after)->map(fn ($v, $k) => str_replace('_', ' ', $k).' → '.($v ?? 'empty'))->implode('; ') }}</p>@endif
                <p class="mt-1 text-sm text-ink-muted">Reason: {{ $r->reason }} · Evidence: {{ $r->evidence }}</p>
                @if ($writable)
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <x-alt.button variant="secondary" wire:click="dismissRequest('{{ $r->id }}')">Close without change</x-alt.button>
                        @if ($canManage && ($r->kind === 'correction' || $r->other))
                            @if ($r->kind === 'merge')
                                <x-alt.field.select name="survivor.{{ $r->id }}" label="Keep which Learner ID?" :placeholder="null"
                                    :options="['other' => $r->other->learner_id, 'learner' => $r->learner->learner_id]" wire:model="survivor.{{ $r->id }}" />
                            @endif
                            <x-alt.button wire:click="proposeRequest('{{ $r->id }}')">Propose this change</x-alt.button>
                        @endif
                    </div>
                @endif
            </x-alt.card>
        @empty
            <p class="text-sm">No requests from schools.</p>
        @endforelse
    </section>

    <section aria-labelledby="h-merges">
        <h2 id="h-merges" class="mb-3 text-lg font-semibold">Recent merges</h2>
        @forelse ($merges as $m)
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2 rounded-md border border-line p-3 text-sm" data-merge-event>
                <span>{{ $learnersById[$m->merged_learner_id]?->learner_id }} merged into {{ $learnersById[$m->survivor_learner_id]?->learner_id }} on {{ $m->occurred_at->format('j M Y') }}</span>
                @if ($canManage)<x-alt.button size="sm" variant="secondary" icon="undo-2" wire:click="proposeUnmerge('{{ $m->id }}')">Propose undo</x-alt.button>@endif
            </div>
        @empty
            <p class="text-sm">No merges yet.</p>
        @endforelse
    </section>
</div>
