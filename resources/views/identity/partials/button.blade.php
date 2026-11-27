<button type="{{ $type ?? 'submit' }}" @isset($click) wire:click="{{ $click }}" @endisset wire:loading.attr="disabled"
        class="{{ ($secondary ?? false) ? 'border-2 border-slate-700 bg-white text-slate-900' : 'bg-blue-800 text-white' }} inline-flex min-h-11 w-full items-center justify-center rounded-md px-4 py-2 text-base font-semibold focus:outline-none focus:ring-4 focus:ring-blue-300 disabled:opacity-60">
    {{ $text }}
</button>
