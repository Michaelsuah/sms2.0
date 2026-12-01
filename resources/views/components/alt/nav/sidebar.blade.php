{{-- Responsive sidebar (§30.2). Fixed on large screens; on phones and tablets it is a dialog opened from the topbar
     menu button (Alpine "nav" state of the layout), with focus trapped while open. --}}
@props(['shell'])
<aside class="hidden w-72 shrink-0 flex-col bg-brand-950 text-white lg:flex" data-print="hide" data-sidebar>
    <div class="flex h-16 items-center gap-2 border-b border-brand-800 px-5">
        <x-alt.icon name="graduation-cap" size="1.75rem" class="text-brand-200" />
        <div class="leading-tight">
            <a href="{{ $shell->homeUrl }}" class="block text-base font-bold text-white">AfroLandTech SMS</a>
            <span class="block text-sm text-brand-200">{{ $shell->domainLabel }}</span>
        </div>
    </div>
    <div class="flex-1 overflow-y-auto px-3 py-4"><x-alt.nav.menu :shell="$shell" /></div>
</aside>

<div x-show="nav" x-cloak class="fixed inset-0 z-50 lg:hidden" data-print="hide" data-mobile-nav>
    <div x-show="nav" x-transition.opacity class="absolute inset-0 bg-ink/60" x-on:click="nav = false" aria-hidden="true"></div>
    <div x-show="nav" x-trap.inert.noscroll="nav" x-on:keydown.escape.window="nav = false" role="dialog" aria-modal="true" aria-label="Main menu"
         class="absolute inset-y-0 left-0 flex w-80 max-w-[85vw] flex-col bg-brand-950 text-white">
        <div class="flex h-16 items-center justify-between border-b border-brand-800 px-4">
            <span class="text-base font-bold">{{ $shell->domainLabel }}</span>
            <button type="button" x-on:click="nav = false" class="flex size-11 items-center justify-center rounded-control text-white hover:bg-brand-800">
                <x-alt.icon name="x" label="Close menu" size="1.5rem" />
            </button>
        </div>
        <div class="flex-1 overflow-y-auto px-3 py-4"><x-alt.nav.menu :shell="$shell" /></div>
    </div>
</div>
