<x-alt.button :variant="($secondary ?? false) ? 'secondary' : 'primary'" wire:click="{{ $click }}" wire:loading.attr="disabled">{{ $text }}</x-alt.button>
