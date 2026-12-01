{{-- State badge: text + icon, never colour only (§30.5). --}}
@php($status = ['active' => 'success', 'read_only' => 'warning', 'scheduled' => 'info', 'inactive' => 'neutral'][$state->value] ?? 'neutral')
<x-alt.badge :status="$status" data-state="{{ $state->value }}">{{ $state->label() }}</x-alt.badge>
