<div>
    <h1 class="mb-2 text-2xl font-semibold">Our modules</h1>
    <p class="mb-4 text-base text-slate-700">These are the parts of the system available to your school. AfroLandTech switches modules on and off. You can ask for a change below.</p>
    @if ($notice)<div role="status" class="mb-4 rounded-md border-2 border-green-800 bg-white p-3"><span class="font-semibold">Done:</span> {{ $notice }}</div>@endif
    <ul class="mb-6 grid gap-2 md:grid-cols-2" data-testid="modules">
        @foreach ($modules as $m)
            <li class="rounded-md border-2 border-slate-300 bg-white p-3"><span class="font-semibold">{{ $m['feature']->name }}</span> @include('features::partials.state', ['state' => $m['state']])</li>
        @endforeach
    </ul>
    <h2 class="mb-2 text-xl font-semibold">Ask AfroLandTech for a change</h2>
    @error('request')<p role="alert" class="mb-3 rounded-md border-2 border-red-800 bg-white p-3 font-semibold text-red-800">Problem: {{ $message }}</p>@enderror
    <div class="mb-6 rounded-md border-2 border-slate-300 bg-white p-4">
        <label class="block text-sm font-medium" for="featureKey">Module</label>
        <select id="featureKey" wire:model="featureKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
            <option value="">Choose…</option>
            @foreach ($requestable as $m) <option value="{{ $m['feature']->key }}">{{ $m['feature']->name }}</option> @endforeach
        </select>
        <fieldset class="mb-2"><legend class="text-sm font-medium">Change</legend>
            <label class="mr-4"><input type="radio" wire:model="change" value="activate"> Switch on</label>
            <label><input type="radio" wire:model="change" value="deactivate"> Switch off</label>
        </fieldset>
        <label class="block text-sm font-medium" for="reason">Why does your school need this?</label>
        <textarea id="reason" wire:model="reason" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1"></textarea>
        <button type="button" wire:click="submit" class="min-h-11 rounded-md bg-blue-800 px-4 py-2 font-semibold text-white">Send request</button>
    </div>
    <h2 class="mb-2 text-xl font-semibold">Our requests</h2>
    <ul>
        @forelse ($requests as $q)
            <li class="mb-1">{{ ucfirst($q->requested_change) }} {{ $q->feature_key }} — {{ $q->status->value }}@if ($q->decision_note): {{ $q->decision_note }}@endif
                @if ($q->status->value === 'open') <button type="button" class="text-blue-800 underline" wire:click="withdraw('{{ $q->id }}')">Withdraw</button>@endif</li>
        @empty <li>No requests yet.</li> @endforelse
    </ul>
</div>
