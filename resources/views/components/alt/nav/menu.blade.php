{{-- The domain menu (§30.2 sidebar). Items are prepared by App\View\Shell\ShellComposer. --}}
@props(['shell'])
<nav aria-label="Main menu">
    <ul class="space-y-1" data-menu="{{ $shell->menuDomain }}">
        @foreach ($shell->menu as $item)
            <li>
                <a href="{{ \App\View\SafeUrl::href($item['url']) ?? '#' }}" @if ($item['active']) aria-current="page" @endif
                   @class([
                       'flex min-h-touch items-center gap-3 rounded-control px-3 py-2 text-base font-medium',
                       'bg-brand-700 text-white' => $item['active'],
                       'text-brand-50 hover:bg-brand-800' => ! $item['active'],
                   ])>
                    <x-alt.icon :name="$item['icon']" /><span>{{ $item['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
