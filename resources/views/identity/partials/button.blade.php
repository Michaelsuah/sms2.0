{{-- Full-width form button (Prompt 06; Prompt 09: x-alt.button). --}}
<x-alt.button :type="$type ?? 'submit'" :variant="($secondary ?? false) ? 'secondary' : 'primary'" class="w-full"
    wire:loading.attr="disabled" :wire:click="$click ?? null">{{ $text }}</x-alt.button>
