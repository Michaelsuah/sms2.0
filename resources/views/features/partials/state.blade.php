{{-- State badge: text, not colour only (§30.5). --}}
@php($styles = ['active' => 'border-green-800', 'read_only' => 'border-amber-700', 'scheduled' => 'border-blue-800', 'inactive' => 'border-slate-500'])
<span class="inline-block rounded border-2 {{ $styles[$state->value] ?? 'border-slate-500' }} bg-white px-2 py-0.5 text-sm font-semibold" data-state="{{ $state->value }}">{{ $state->label() }}</span>
