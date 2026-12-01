<div>
    <h1 class="mb-2 text-2xl font-semibold">Bulk activation</h1>
    <p class="mb-4 text-base text-slate-700">Change one feature for several schools or for every school on a plan. Each school is checked on its own. A bulk deactivation has no per-school preview: to Read-only, pending items are carried into Read-only; to Inactive, a school with pending items is blocked and must be done on its own page.</p>
    @include('features::partials.notice')
    @include('features::partials.error', ['key' => 'form'])
    <div class="mb-6 rounded-md border-2 border-slate-300 bg-white p-4">
        <label class="block text-sm font-medium" for="featureKey">Feature</label>
        <select id="featureKey" wire:model="featureKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
            <option value="">Choose…</option>
            @foreach ($features as $f) <option value="{{ $f->key }}">{{ $f->name }} ({{ $f->key }})</option> @endforeach
        </select>
        <fieldset class="mb-2"><legend class="text-sm font-medium">Action</legend>
            <label class="mr-4"><input type="radio" wire:model="action" value="activate"> Activate</label>
            <label class="mr-4"><input type="radio" wire:model="action" value="read_only"> Read-only</label>
            <label><input type="radio" wire:model="action" value="inactive"> Inactive</label>
        </fieldset>
        <fieldset class="mb-2"><legend class="text-sm font-medium">Schools</legend>
            <label class="mr-4"><input type="radio" wire:model.live="mode" value="schools"> Selected schools</label>
            <label><input type="radio" wire:model.live="mode" value="plan"> All schools on a plan</label>
        </fieldset>
        @if ($mode === 'plan')
            <label class="block text-sm font-medium" for="planKey">Plan</label>
            <select id="planKey" wire:model="planKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($plans as $p) <option value="{{ $p->key }}">{{ $p->name }} ({{ $p->key }})</option> @endforeach
            </select>
        @else
            <div class="mb-2 max-h-48 overflow-y-auto rounded border border-slate-300 p-2">
                @foreach ($tenants as $t) <label class="block"><input type="checkbox" wire:model="schools" value="{{ $t->key }}"> {{ $t->key }} ({{ $t->status->value }})</label> @endforeach
            </div>
        @endif
        @include('features::partials.input', ['id' => 'reason', 'label' => 'Reason', 'model' => 'reason'])
        @include('features::partials.input', ['id' => 'at', 'label' => 'Schedule activation for (optional, UTC)', 'model' => 'at', 'type' => 'datetime-local'])
        @include('features::partials.button', ['click' => 'run', 'text' => 'Apply'])
    </div>
    @if ($results !== [])
        <h2 class="mb-2 text-xl font-semibold">Result per school</h2>
        <ul class="text-base" data-testid="bulk-results">@foreach ($results as $school => $result)<li><strong>{{ $school }}</strong>: {{ $result }}</li>@endforeach</ul>
    @endif
</div>
