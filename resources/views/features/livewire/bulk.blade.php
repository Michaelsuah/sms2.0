<div @if ($previews !== [] && in_array(null, $impact, true)) wire:poll.2s @endif>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Bulk activation</h1>
    <p class="mb-4 text-base text-ink-muted">Change one feature for several schools or for every school on a plan. Each school is checked on its own. A bulk deactivation first builds an impact preview inside each school. To Read-only, pending items are carried into Read-only; to Inactive, a school with pending items is refused and must be done on its own page.</p>
    @include('features::partials.notice')
    @include('features::partials.error', ['key' => 'form'])
    <div class="mb-6 rounded-control border-2 border-line bg-surface p-4">
        <label class="mb-1 block text-base font-semibold text-ink" for="featureKey">Feature</label>
        <select id="featureKey" wire:model="featureKey" class="alt-control mb-2">
            <option value="">Choose…</option>
            @foreach ($features as $f) <option value="{{ $f->key }}">{{ $f->name }} ({{ $f->key }})</option> @endforeach
        </select>
        <fieldset class="mb-2"><legend class="text-base font-semibold text-ink">Action</legend>
            <label class="mr-4"><input type="radio" wire:model="action" value="activate"> Activate</label>
            <label class="mr-4"><input type="radio" wire:model="action" value="read_only"> Read-only</label>
            <label><input type="radio" wire:model="action" value="inactive"> Inactive</label>
        </fieldset>
        <fieldset class="mb-2"><legend class="text-base font-semibold text-ink">Schools</legend>
            <label class="mr-4"><input type="radio" wire:model.live="mode" value="schools"> Selected schools</label>
            <label><input type="radio" wire:model.live="mode" value="plan"> All schools on a plan</label>
        </fieldset>
        @if ($mode === 'plan')
            <label class="mb-1 block text-base font-semibold text-ink" for="planKey">Plan</label>
            <select id="planKey" wire:model="planKey" class="alt-control mb-2">
                <option value="">Choose…</option>
                @foreach ($plans as $p) <option value="{{ $p->key }}">{{ $p->name }} ({{ $p->key }})</option> @endforeach
            </select>
        @else
            <div class="mb-2 max-h-48 overflow-y-auto rounded border border-line p-2">
                @foreach ($tenants as $t) <label class="block"><input type="checkbox" wire:model="schools" value="{{ $t->key }}"> {{ $t->key }} ({{ $t->status->value }})</label> @endforeach
            </div>
        @endif
        @include('features::partials.input', ['id' => 'reason', 'label' => 'Reason', 'model' => 'reason'])
        @include('features::partials.input', ['id' => 'at', 'label' => 'Schedule activation for (optional, UTC)', 'model' => 'at', 'type' => 'datetime-local'])
        @if ($action !== 'activate')
            @include('features::partials.button', ['click' => 'preview', 'text' => 'Preview the impact', 'secondary' => true])
        @endif
        @include('features::partials.button', ['click' => 'run', 'text' => 'Apply'])
    </div>
    @if ($previews !== [])
        <h2 class="mb-2 text-xl font-semibold">Impact per school</h2>
        <table class="mb-6 w-full border-collapse bg-surface text-sm" data-testid="bulk-impact">
            <caption class="sr-only">Impact per school</caption>
            <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left"><th scope="col" class="p-2">School</th><th scope="col" class="p-2">Pending items</th><th scope="col" class="p-2">Users affected</th><th scope="col" class="p-2">Must be changed first</th></tr></thead>
            <tbody>
            @foreach ($impact as $school => $p)
                <tr class="border-b border-line"><td class="p-2">{{ $school }}</td>
                    @if ($p)
                        <td class="p-2">{{ count($p->pendingItems) }}</td><td class="p-2">{{ $p->affectedUsers }}</td><td class="p-2">{{ $p->activeDependents === [] ? 'none' : implode(', ', $p->activeDependents) }}</td>
                    @else
                        <td class="p-2" colspan="3">Preparing…</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if ($results !== [])
        <h2 class="mb-2 text-xl font-semibold">Result per school</h2>
        <ul class="text-base" data-testid="bulk-results">@foreach ($results as $school => $result)<li><strong>{{ $school }}</strong>: {{ $result }}</li>@endforeach</ul>
    @endif
</div>
