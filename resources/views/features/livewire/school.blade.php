<div @if ($previewId && ! $preview) wire:poll.2s @endif>
    <h1 class="mb-1 text-2xl font-semibold">Features of school {{ $tenant->key }}</h1>
    <p class="mb-4 text-base text-slate-700">Status: {{ $tenant->status->value }}. Plan: {{ $tenant->plan_ref ?? 'none' }}. Base record features are always active and are not listed. Times are UTC.</p>
    @include('features::partials.notice')

    <section class="mb-6 grid gap-4 md:grid-cols-2" aria-label="Changes">
        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">Activate</h2>
            @include('features::partials.error', ['key' => 'activate'])
            <label class="block text-sm font-medium" for="activateKey">Feature</label>
            <select id="activateKey" wire:model="activateKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($rows as $r) <option value="{{ $r['feature']->key }}">{{ $r['feature']->name }}</option> @endforeach
            </select>
            @include('features::partials.input', ['id' => 'activateReason', 'label' => 'Reason', 'model' => 'activateReason'])
            @include('features::partials.input', ['id' => 'activateAt', 'label' => 'Schedule for (optional, UTC)', 'model' => 'activateAt', 'type' => 'datetime-local'])
            @include('features::partials.button', ['click' => 'activate', 'text' => 'Activate'])
        </div>

        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">Deactivate</h2>
            <p class="mb-2 text-sm text-slate-700">Nothing is deleted. Read-only keeps viewing, printing and export; Inactive hides the module and keeps its records untouched.</p>
            @include('features::partials.error', ['key' => 'deactivate'])
            <label class="block text-sm font-medium" for="deactivateKey">Feature</label>
            <select id="deactivateKey" wire:model="deactivateKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($rows as $r) @continue(! $r['feature']->deactivatable) <option value="{{ $r['feature']->key }}">{{ $r['feature']->name }}</option> @endforeach
            </select>
            <fieldset class="mb-2"><legend class="text-sm font-medium">Change to</legend>
                <label class="mr-4"><input type="radio" wire:model="deactivateTarget" value="read_only"> Read-only</label>
                <label><input type="radio" wire:model="deactivateTarget" value="inactive"> Inactive</label>
            </fieldset>
            @include('features::partials.button', ['click' => 'previewDeactivation', 'text' => 'Preview the impact', 'secondary' => true])

            @if ($previewId)
                <div class="mt-4 border-t-2 border-slate-300 pt-3" data-testid="impact-preview">
                    @if (! $preview)
                        <p role="status">Preparing the impact preview inside the school…</p>
                    @else
                        <h3 class="mb-1 font-semibold">Impact of changing {{ $catalog[$preview->featureKey]->name ?? $preview->featureKey }} to {{ $previewTarget === 'inactive' ? 'Inactive' : 'Read-only' }}</h3>
                        <ul class="mb-2 list-disc pl-5 text-sm">
                            <li>Features that stop with it: {{ implode(', ', array_map(fn ($k) => $catalog[$k]->name ?? $k, $preview->features)) }}</li>
                            <li>Users affected (hold a permission of it): {{ $preview->affectedUsers }}</li>
                            <li>Other features that rely on it and must be changed first:
                                {{ $preview->activeDependents === [] ? 'none' : implode(', ', $preview->activeDependents) }}</li>
                            <li>Pending items: {{ count($preview->pendingItems) }}</li>
                        </ul>
                        @foreach ($preview->pendingItems as $ref => $item)
                            <fieldset class="mb-2 rounded border border-slate-300 p-2">
                                <legend class="text-sm font-semibold">{{ $item['label'] }}</legend>
                                <label class="mr-4"><input type="radio" wire:model="resolutions.{{ $ref }}.action" value="cancel"> Cancel</label>
                                @if ($previewTarget === 'read_only')<label><input type="radio" wire:model="resolutions.{{ $ref }}.action" value="carry"> Carry into Read-only</label>@endif
                                <input type="text" aria-label="Reason for cancelling {{ $item['label'] }}" wire:model="resolutions.{{ $ref }}.reason" placeholder="Reason for cancelling" class="mt-1 block w-full rounded-md border-2 border-slate-500 px-2 py-1">
                            </fieldset>
                        @endforeach
                        <p class="mb-2 text-sm text-slate-700">Items completed in the school before you confirm drop out by themselves.</p>
                        @include('features::partials.input', ['id' => 'deactivateReason', 'label' => 'Reason (shown to the school)', 'model' => 'deactivateReason'])
                        @include('features::partials.input', ['id' => 'deactivateAt', 'label' => 'Schedule for (optional, UTC)', 'model' => 'deactivateAt', 'type' => 'datetime-local'])
                        @include('features::partials.button', ['click' => 'confirmDeactivation', 'text' => 'Confirm deactivation'])
                    @endif
                </div>
            @endif
        </div>
    </section>

    <h2 class="mb-2 text-xl font-semibold">Feature states</h2>
    @include('features::partials.error', ['key' => 'cancel'])
    <div class="mb-6 overflow-x-auto">
        <table class="w-full border-collapse bg-white text-sm">
            <caption class="sr-only">Feature states of this school</caption>
            <thead><tr class="border-b-2 border-slate-700 text-left">
                <th scope="col" class="p-2">Feature</th><th scope="col" class="p-2">Set state</th><th scope="col" class="p-2">In effect</th><th scope="col" class="p-2">Entitled</th><th scope="col" class="p-2">Why not fully usable / schedule</th>
            </tr></thead>
            <tbody>
            @foreach ($rows as $r)
                <tr class="border-b border-slate-300 align-top" data-feature="{{ $r['feature']->key }}">
                    <td class="p-2"><span class="font-semibold">{{ $r['feature']->name }}</span><br><code>{{ $r['feature']->key }}</code></td>
                    <td class="p-2">@include('features::partials.state', ['state' => $r['stored']])</td>
                    <td class="p-2">@include('features::partials.state', ['state' => $r['effective']])</td>
                    <td class="p-2">{{ $r['entitled'] ? 'Yes' : 'No' }}</td>
                    <td class="p-2">
                        @foreach ($r['reasons'] as $why) <span class="block">{{ $why }}</span> @endforeach
                        @if ($r['activate_at'] || $r['deactivate_at'])
                            <span class="block font-semibold">
                                @if ($r['activate_at']) Activation on {{ $r['activate_at']->format('Y-m-d H:i') }}. @endif
                                @if ($r['deactivate_at']) {{ $r['deactivate_to']?->label() }} on {{ $r['deactivate_at']->format('Y-m-d H:i') }}. @endif
                            </span>
                            <input type="text" aria-label="Reason for cancelling the schedule" wire:model="cancelReason" placeholder="Reason" class="mt-1 rounded border-2 border-slate-500 px-2 py-1">
                            <button type="button" class="text-blue-800 underline" wire:click="cancelSchedule('{{ $r['feature']->key }}')">Cancel schedule</button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <section class="mb-6 grid gap-4 md:grid-cols-2">
        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">Overrides</h2>
            @include('features::partials.error', ['key' => 'override'])
            <label class="block text-sm font-medium" for="overrideKey">Feature</label>
            <select id="overrideKey" wire:model="overrideKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($rows as $r) <option value="{{ $r['feature']->key }}">{{ $r['feature']->name }}</option> @endforeach
            </select>
            <fieldset class="mb-2"><legend class="text-sm font-medium">Effect</legend>
                <label class="mr-4"><input type="radio" wire:model="overrideEffect" value="grant"> Grant</label>
                <label><input type="radio" wire:model="overrideEffect" value="withhold"> Withhold</label>
            </fieldset>
            @include('features::partials.input', ['id' => 'overrideReason', 'label' => 'Reason', 'model' => 'overrideReason'])
            @include('features::partials.input', ['id' => 'overrideEndsAt', 'label' => 'End (optional, UTC)', 'model' => 'overrideEndsAt', 'type' => 'datetime-local'])
            @include('features::partials.button', ['click' => 'addOverride', 'text' => 'Record override'])
            <ul class="mt-3 text-sm">
                @foreach ($overrides as $o)
                    <li class="mb-1">{{ ucfirst($o->effect->value) }} <code>{{ $o->feature_key }}</code> — {{ $o->reason }}
                        @if ($o->ends_at) (until {{ $o->ends_at->format('Y-m-d H:i') }}) @endif
                        @if ($o->revoked_at) <strong>revoked</strong> @else
                            <input type="text" aria-label="Reason for revoking" wire:model="revokeReason" placeholder="Reason" class="rounded border-2 border-slate-500 px-1">
                            <button type="button" class="text-blue-800 underline" wire:click="revokeOverride('{{ $o->id }}')">Revoke</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">Plan</h2>
            @include('features::partials.error', ['key' => 'plan'])
            <label class="block text-sm font-medium" for="planKey">Plan</label>
            <select id="planKey" wire:model="planKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">No plan</option>
                @foreach ($plans as $p) <option value="{{ $p->key }}">{{ $p->name }} ({{ $p->key }})</option> @endforeach
            </select>
            @include('features::partials.input', ['id' => 'planReason', 'label' => 'Reason', 'model' => 'planReason'])
            @include('features::partials.button', ['click' => 'assignPlan', 'text' => 'Change plan'])
            @if ($requests->isNotEmpty())
                <h3 class="mt-4 font-semibold">Open requests from the school</h3>
                <ul class="text-sm">@foreach ($requests as $q)<li>{{ ucfirst($q->requested_change) }} <code>{{ $q->feature_key }}</code>: {{ $q->reason }}</li>@endforeach</ul>
                <a class="text-blue-800 underline" href="{{ route('platform.features.history') }}">Decide on requests</a>
            @endif
        </div>
    </section>

    <h2 class="mb-2 text-xl font-semibold">History</h2>
    @include('features::partials.history', ['history' => $history, 'tenantKeys' => [$tenant->id => $tenant->key]])
</div>
