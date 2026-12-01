<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Our modules</h1>
    <p class="mb-4 text-base text-ink-muted">These are the parts of the system available to your school. AfroLandTech switches modules on and off. You can ask for a change below.</p>
    @if ($notice)<div role="status" class="mb-4 rounded-control border-2 border-success-line bg-surface p-3"><span class="font-semibold">Done:</span> {{ $notice }}</div>@endif
    <ul class="mb-6 grid gap-2 md:grid-cols-2" data-testid="modules">
        @foreach ($modules as $m)
            <li class="rounded-control border-2 border-line bg-surface p-3"><span class="font-semibold">{{ $m['feature']->name }}</span> @include('features::partials.state', ['state' => $m['state']])</li>
        @endforeach
    </ul>
    <h2 class="mb-2 text-xl font-semibold">Ask AfroLandTech for a change</h2>
    @error('request')<p role="alert" class="mb-3 rounded-control border-2 border-danger-line bg-surface p-3 font-semibold text-danger-fg">Problem: {{ $message }}</p>@enderror
    <div class="mb-6 rounded-control border-2 border-line bg-surface p-4">
        <label class="mb-1 block text-base font-semibold text-ink" for="featureKey">Module</label>
        <select id="featureKey" wire:model="featureKey" class="alt-control mb-2">
            <option value="">Choose…</option>
            @foreach ($requestable as $m) <option value="{{ $m['feature']->key }}">{{ $m['feature']->name }}</option> @endforeach
        </select>
        <fieldset class="mb-2"><legend class="text-base font-semibold text-ink">Change</legend>
            <label class="mr-4"><input type="radio" wire:model="change" value="activate"> Switch on</label>
            <label><input type="radio" wire:model="change" value="deactivate"> Switch off</label>
        </fieldset>
        <label class="mb-1 block text-base font-semibold text-ink" for="reason">Why does your school need this?</label>
        <textarea id="reason" wire:model="reason" class="alt-control mb-2"></textarea>
        <button type="button" wire:click="submit" class="min-h-11 rounded-control bg-brand-700 px-4 py-2 font-semibold text-white">Send request</button>
    </div>
    <h2 class="mb-2 text-xl font-semibold">Our requests</h2>
    <ul>
        @forelse ($requests as $q)
            <li class="mb-1">{{ ucfirst($q->requested_change) }} {{ $q->feature_key }} — {{ $q->status->value }}@if ($q->decision_note): {{ $q->decision_note }}@endif
                @if ($q->status->value === 'open') <button type="button" class="alt-link inline-flex min-h-touch items-center" wire:click="withdraw('{{ $q->id }}')">Withdraw</button>@endif</li>
        @empty <li>No requests yet.</li> @endforelse
    </ul>
</div>
