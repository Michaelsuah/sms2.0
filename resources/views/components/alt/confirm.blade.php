{{-- Confirmation before an important action (§30.4). States exactly what will happen, then either calls the Livewire
     action (action="method", args=[...]) or submits the enclosing form. The server action MUST authorize again:
     this component only asks the person; it never decides whether they may do it.
     <x-alt.confirm action="deactivate" :args="[$id]" title="Deactivate Library?" text="Library will become read-only for
       St. Mary's. No records are deleted." confirm-text="Yes, deactivate" danger>Deactivate</x-alt.confirm> --}}
@props(['title', 'text', 'action' => null, 'args' => [], 'confirmText' => 'Yes, continue', 'cancelText' => 'Cancel', 'danger' => false, 'variant' => null, 'icon' => null])
<x-alt.button :variant="$variant ?? ($danger ? 'danger' : 'primary')" :icon="$icon"
    x-data="altConfirm" x-on:click.prevent="run()" x-bind:disabled="busy" x-bind:aria-busy="busy ? 'true' : 'false'"
    data-confirm-title="{{ $title }}" data-confirm-text="{{ $text }}" data-confirm-yes="{{ $confirmText }}" data-confirm-no="{{ $cancelText }}"
    data-confirm-danger="{{ $danger ? '1' : '0' }}" :data-confirm-action="$action" :data-confirm-args="$action ? json_encode(array_values($args)) : null"
    {{ $attributes }}>{{ $slot }}</x-alt.button>
