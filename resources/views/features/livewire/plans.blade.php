<div>
    <h1 class="mb-2 text-2xl font-semibold">Plans and entitlements</h1>
    <p class="mb-4 text-base text-slate-700">A plan lists the centrally activated features its schools are entitled to. Prices are not set here.</p>
    @include('features::partials.notice')
    <section class="mb-6 grid gap-4 md:grid-cols-2">
        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">New plan</h2>
            @include('features::partials.error', ['key' => 'create'])
            @include('features::partials.input', ['id' => 'newKey', 'label' => 'Plan code (permanent)', 'model' => 'newKey'])
            @include('features::partials.input', ['id' => 'newName', 'label' => 'Name', 'model' => 'newName'])
            @include('features::partials.input', ['id' => 'newDescription', 'label' => 'Description (optional)', 'model' => 'newDescription'])
            @include('features::partials.button', ['click' => 'createPlan', 'text' => 'Create plan'])
        </div>
        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">Plans</h2>
            <ul class="text-base">@foreach ($plans as $p)<li>{{ $p->name }} (<code>{{ $p->key }}</code>) — {{ $p->is_active ? 'active' : 'not active' }}, {{ $schoolCounts[$p->key] ?? 0 }} school(s)</li>@endforeach</ul>
        </div>
    </section>
    <div class="rounded-md border-2 border-slate-300 bg-white p-4">
        <h2 class="mb-2 text-lg font-semibold">Entitlements</h2>
        @include('features::partials.error', ['key' => 'entitlements'])
        <label class="block text-sm font-medium" for="planKey">Plan</label>
        <select id="planKey" wire:model.live="planKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
            <option value="">Choose…</option>
            @foreach ($plans as $p) <option value="{{ $p->key }}">{{ $p->name }} ({{ $p->key }})</option> @endforeach
        </select>
        @if ($plan)
            <div class="mb-2 grid max-h-96 gap-1 overflow-y-auto md:grid-cols-2">
                @foreach ($features as $f) <label><input type="checkbox" wire:model="selected" value="{{ $f->key }}"> {{ $f->name }} <code class="text-xs">{{ $f->key }}</code></label> @endforeach
            </div>
            @include('features::partials.input', ['id' => 'reason', 'label' => 'Reason', 'model' => 'reason'])
            @include('features::partials.button', ['click' => 'saveEntitlements', 'text' => 'Save entitlements'])
            <span class="ml-2">@include('features::partials.button', ['click' => 'toggleActive', 'text' => $plan->is_active ? 'Make plan not active' : 'Make plan active', 'secondary' => true])</span>
        @endif
    </div>
</div>
