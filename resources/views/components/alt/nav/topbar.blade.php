{{-- Topbar: menu button (small screens), page context, domain switcher and the profile menu (§30.2). --}}
@props(['shell', 'title' => null])
<header class="sticky top-0 z-30 border-b border-line bg-surface/95 backdrop-blur" data-print="hide" data-topbar>
    <div class="flex h-16 items-center gap-3 px-4 sm:px-6">
        <button type="button" x-on:click="nav = true" class="flex size-11 items-center justify-center rounded-control text-ink hover:bg-neutral-bg lg:hidden" aria-haspopup="dialog">
            <x-alt.icon name="menu" label="Open main menu" size="1.5rem" />
        </button>
        <p class="min-w-0 flex-1 truncate text-base font-semibold text-ink lg:hidden">{{ $shell->domainLabel }}</p>
        <div class="hidden flex-1 lg:block"></div>
        @if ($shell->switch)
            <div class="hidden sm:block"><x-alt.nav.domain-switcher :switch="$shell->switch" /></div>
        @endif
        <x-alt.dropdown label="Account" icon="chevron-down" data-profile-menu>
            <x-slot:trigger>
                <x-alt.icon name="user-round" />
                <span class="hidden max-w-48 truncate sm:inline">{{ $shell->userName }}</span>
                <span class="sr-only sm:hidden">Account menu for {{ $shell->userName }}</span>
            </x-slot:trigger>
            <p class="border-b border-line px-4 py-2 text-sm text-ink-muted">Signed in as <span class="font-semibold text-ink">{{ $shell->userName }}</span></p>
            @if ($shell->sessionsUrl)
                <x-alt.dropdown-item :href="$shell->sessionsUrl" icon="monitor-smartphone">Where you are signed in</x-alt.dropdown-item>
            @endif
            @if ($shell->switch)
                <div class="sm:hidden">
                    <form method="POST" action="{{ $shell->switch['url'] }}">@csrf
                        <x-alt.dropdown-item type="submit" icon="repeat">{{ $shell->switch['label'] }}</x-alt.dropdown-item>
                    </form>
                </div>
            @endif
            <form method="POST" action="{{ $shell->logoutUrl }}">@csrf
                <x-alt.dropdown-item type="submit" icon="log-out">Sign out</x-alt.dropdown-item>
            </form>
        </x-alt.dropdown>
    </div>
</header>
