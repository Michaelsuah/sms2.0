<div>
    <h1 class="mb-2 text-2xl font-semibold">Feature catalog</h1>
    <p class="mb-4 text-base text-slate-700">Every module, submodule and capability (§8.7.1). B = always active for an active school; C = activated per school; P = platform service. Foundations (authentication, authorization, tenant isolation, audit, integrity, security, backup) are not listed: they can never be switched off.</p>
    @include('features::partials.notice')

    <section class="mb-6 grid gap-4 md:grid-cols-2" aria-label="Change the catalog">
        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">Release status</h2>
            @include('features::partials.error', ['key' => 'release'])
            <label class="block text-sm font-medium" for="releaseKey">Feature</label>
            <select id="releaseKey" wire:model="releaseKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($all as $f) @continue(in_array($f->key, $fixed, true)) <option value="{{ $f->key }}">{{ $f->name }} ({{ $f->key }})</option> @endforeach
            </select>
            <label class="block text-sm font-medium" for="releaseStatus">New status</label>
            <select id="releaseStatus" wire:model="releaseStatus" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($statuses as $s) <option value="{{ $s->value }}">{{ $s->label() }}</option> @endforeach
            </select>
            @include('features::partials.input', ['id' => 'releaseReason', 'label' => 'Reason', 'model' => 'releaseReason'])
            @include('features::partials.button', ['click' => 'setRelease', 'text' => 'Change release status'])
        </div>
        <div class="rounded-md border-2 border-slate-300 bg-white p-4">
            <h2 class="mb-2 text-lg font-semibold">Add a dependency</h2>
            @include('features::partials.error', ['key' => 'dependency'])
            <label class="block text-sm font-medium" for="dependencyKey">Feature</label>
            <select id="dependencyKey" wire:model="dependencyKey" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($all as $f) <option value="{{ $f->key }}">{{ $f->name }} ({{ $f->key }})</option> @endforeach
            </select>
            <label class="block text-sm font-medium" for="dependencyRequires">Requires</label>
            <select id="dependencyRequires" wire:model="dependencyRequires" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1">
                <option value="">Choose…</option>
                @foreach ($all as $f) <option value="{{ $f->key }}">{{ $f->name }} ({{ $f->key }})</option> @endforeach
            </select>
            @include('features::partials.input', ['id' => 'dependencyReason', 'label' => 'Reason (also used when removing)', 'model' => 'dependencyReason'])
            @include('features::partials.button', ['click' => 'addDependency', 'text' => 'Add dependency'])
        </div>
    </section>

    @include('features::partials.input', ['id' => 'search', 'label' => 'Search the catalog', 'model' => 'search', 'placeholder' => 'Name or key'])
    <div class="overflow-x-auto">
        <table class="w-full border-collapse bg-white text-sm">
            <caption class="sr-only">Feature catalog</caption>
            <thead><tr class="border-b-2 border-slate-700 text-left">
                <th scope="col" class="p-2">Feature</th><th scope="col" class="p-2">Level</th><th scope="col" class="p-2">Class</th>
                <th scope="col" class="p-2">Release</th><th scope="col" class="p-2">Depends on</th><th scope="col" class="p-2">Schools (active / read-only / scheduled)</th>
            </tr></thead>
            <tbody>
            @foreach ($features as $f)
                <tr class="border-b border-slate-300 align-top" data-feature="{{ $f->key }}">
                    <td class="p-2"><span class="font-semibold">{{ $f->name }}</span><br><code>{{ $f->key }}</code>
                        @if ($f->production_gate)<br><span class="text-xs">Production gate {{ $f->production_gate }}</span>@endif</td>
                    <td class="p-2">{{ $f->level->label() }}@if ($f->parent_key)<br><span class="text-xs">of <code>{{ $f->parent_key }}</code></span>@endif</td>
                    <td class="p-2">{{ $f->activation_class->code() }}</td>
                    <td class="p-2">{{ $f->release_status->label() }}</td>
                    <td class="p-2">
                        @forelse ($dependencies[$f->key] ?? [] as $d)
                            <span class="block"><code>{{ $d->requires_key }}</code>
                                @if ($d->source === 'admin') <button type="button" class="text-blue-800 underline" wire:click="removeDependency('{{ $d->id }}')">remove</button>@endif</span>
                        @empty — @endforelse
                    </td>
                    <td class="p-2">{{ $adoption[$f->key]['active'] ?? 0 }} / {{ $adoption[$f->key]['read_only'] ?? 0 }} / {{ $adoption[$f->key]['scheduled'] ?? 0 }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
