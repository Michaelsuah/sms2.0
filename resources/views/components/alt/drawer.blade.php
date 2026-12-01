{{-- Side panel for supporting information or filters on small screens. Same open/close events and focus rules as
     the modal: $dispatch('alt-drawer-open', { name: 'x' }). --}}
@props(['name', 'title', 'side' => 'right'])
<div x-data="{ open: false, name: @js($name) }"
     x-on:alt-drawer-open.window="if ($event.detail.name === name) open = true"
     x-on:alt-drawer-close.window="if ($event.detail.name === name) open = false"
     x-on:keydown.escape.window="if (open) open = false" data-drawer="{{ $name }}" {{ $attributes }}>
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-50" data-drawer-root="{{ $name }}">
            <div x-show="open" x-transition.opacity class="absolute inset-0 bg-ink/60" x-on:click="open = false" aria-hidden="true"></div>
            <div x-show="open" x-trap.inert.noscroll="open" role="dialog" aria-modal="true" aria-labelledby="drawer-{{ $name }}-title"
                 class="absolute inset-y-0 {{ $side === 'left' ? 'left-0' : 'right-0' }} flex w-full max-w-sm flex-col bg-surface shadow-overlay">
                <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-4">
                    <h2 id="drawer-{{ $name }}-title" class="text-xl font-semibold text-ink">{{ $title }}</h2>
                    <button type="button" x-on:click="open = false" class="flex size-11 items-center justify-center rounded-control text-ink-muted hover:bg-neutral-bg">
                        <x-alt.icon name="x" label="Close" size="1.5rem" />
                    </button>
                </div>
                <div class="flex-1 overflow-y-auto px-5 py-4">{{ $slot }}</div>
            </div>
        </div>
    </template>
</div>
