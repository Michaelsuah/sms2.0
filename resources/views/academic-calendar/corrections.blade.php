<div>
    <x-alt.page-header title="Structure corrections" description="A locked structure changes only when one person asks and another authorized person approves. Both the old and the new version are kept." />
    @if ($canRequest)@include('academic-calendar::partials.nav', ['current' => 'corrections'])@endif
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    @if ($corrections->isEmpty())
        <x-alt.empty-state title="No corrections" description="No one has asked to correct a locked structure." icon="file-pen-line" />
    @endif

    <div class="flex flex-col gap-4">
        @foreach ($corrections as $c)
            <x-alt.card :title="$c->reference.' — '.$c->structure->name.' ('.$c->structure->year->label.')'" data-correction="{{ $c->reference }}">
                <x-slot:actions><x-alt.badge :status="$c->status->badge()">{{ $c->status->label() }}</x-alt.badge></x-slot:actions>
                <dl class="mb-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[10rem_1fr]">
                    <dt class="font-semibold">Asked by</dt><dd>{{ $c->requested_by_name }}, {{ $c->requested_at->format('j M Y H:i') }} UTC</dd>
                    <dt class="font-semibold">Reason</dt><dd>{{ $c->reason }}</dd>
                    @if ($c->decided_at && $c->decided_by_name)
                        <dt class="font-semibold">Decided by</dt><dd>{{ $c->decided_by_name }}, {{ $c->decided_at->format('j M Y H:i') }} UTC — {{ $c->decision_reason }}</dd>
                    @endif
                    @if ($c->applied_version)<dt class="font-semibold">Result</dt><dd>Structure is now version {{ $c->applied_version }} (was {{ $c->base_version }})</dd>@endif
                </dl>
                <div class="grid gap-4 md:grid-cols-2 text-sm">
                    <div data-before><h3 class="mb-1 font-semibold">Before (version {{ $c->base_version }})</h3>
                        @include('academic-calendar::partials.tree-preview', ['nodes' => $c->before_config['nodes'], 'levels' => $c->before_config['levels'], 'yearLabel' => $c->structure->year->label, 'depth' => 0])</div>
                    <div data-after><h3 class="mb-1 font-semibold">After</h3>
                        @include('academic-calendar::partials.tree-preview', ['nodes' => $c->after_config['nodes'], 'levels' => $c->after_config['levels'], 'yearLabel' => $c->structure->year->label, 'depth' => 0])</div>
                </div>

                @if ($writable && $c->status->value === 'pending')
                    <div class="mt-4 flex flex-col gap-3">
                        @if ($canApprove && $c->requested_by !== $me)
                            <x-alt.field.textarea name="decision_reason" label="Your reason" wire:model="decision_reason" rows="2" required help="Required, at least 5 characters." />
                            <div class="flex flex-wrap gap-2">
                                <x-alt.confirm action="approve" :args="[$c->id]" :title="'Approve '.$c->reference.'?'" text="The structure changes at once. Its records keep pointing at the same parts; the previous version is kept in the history." confirm-text="Yes, approve and apply" icon="check">Approve and apply</x-alt.confirm>
                                <x-alt.button variant="secondary" icon="x" wire:click="reject('{{ $c->id }}')">Do not approve</x-alt.button>
                            </div>
                        @elseif ($c->requested_by === $me)
                            <p class="text-sm text-ink-muted">You asked for this correction, so someone else must approve it.</p>
                            <div><x-alt.button variant="secondary" icon="undo-2" wire:click="withdraw('{{ $c->id }}')">Withdraw</x-alt.button></div>
                        @endif
                    </div>
                @endif
            </x-alt.card>
        @endforeach
    </div>
</div>
