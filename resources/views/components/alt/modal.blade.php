{{-- Modal dialog (§30.4: add, edit, view, assign). Focus is trapped while open and returns to the opener on close
     (Alpine x-trap, bundled with Livewire); Escape and the close button close it; the page behind is inert.
     Open:  $dispatch('alt-modal-open', { name: 'x' })  or from Livewire  $this->dispatch('alt-modal-open', name: 'x')
     Close: $dispatch('alt-modal-close', { name: 'x' }). Never use a modal for a confirmation: use <x-alt.confirm>. --}}
@props(['name', 'title', 'description' => null, 'maxWidth' => 'lg', 'open' => false])
@php($widths = ['sm' => 'sm:max-w-sm', 'md' => 'sm:max-w-md', 'lg' => 'sm:max-w-lg', 'xl' => 'sm:max-w-2xl', '2xl' => 'sm:max-w-4xl'])
<div x-data="{ open: @js((bool) $open), name: @js($name) }"
     x-on:alt-modal-open.window="if ($event.detail.name === name) open = true"
     x-on:alt-modal-close.window="if ($event.detail.name === name) open = false"
     x-on:keydown.escape.window="if (open) open = false"
     data-modal="{{ $name }}" {{ $attributes }}>
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-0 sm:items-center sm:p-4" data-modal-root="{{ $name }}">
            <div x-show="open" x-transition.opacity class="absolute inset-0 bg-ink/60" x-on:click="open = false" aria-hidden="true"></div>
            <div x-show="open" x-trap.inert.noscroll="open" x-transition role="dialog" aria-modal="true"
                 aria-labelledby="modal-{{ $name }}-title" @if ($description) aria-describedby="modal-{{ $name }}-description" @endif
                 class="relative max-h-[90vh] w-full overflow-y-auto rounded-t-card bg-surface shadow-overlay sm:rounded-card {{ $widths[$maxWidth] ?? $widths['lg'] }}">
                <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
                    <div>
                        <h2 id="modal-{{ $name }}-title" class="text-xl font-semibold text-ink">{{ $title }}</h2>
                        @if ($description)<p id="modal-{{ $name }}-description" class="text-sm text-ink-muted">{{ $description }}</p>@endif
                    </div>
                    <button type="button" x-on:click="open = false" class="flex size-11 shrink-0 items-center justify-center rounded-control text-ink-muted hover:bg-neutral-bg" data-modal-close>
                        <x-alt.icon name="x" label="Close" size="1.5rem" />
                    </button>
                </div>
                <div class="px-5 py-4">{{ $slot }}</div>
                @isset($footer)<div class="flex flex-wrap justify-end gap-3 border-t border-line px-5 py-4">{{ $footer }}</div>@endisset
            </div>
        </div>
    </template>
</div>
