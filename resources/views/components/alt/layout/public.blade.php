{{-- Public pages (central public website, school websites, verification pages; Prompt 33). CSS only: no Livewire and
     no Alpine, so the page stays within the 100 KB budget (§24.1). The menu on phones uses <details>, which needs
     no JavaScript. Pass $nav as a list of [label, url]. --}}
@props(['title' => null, 'fullTitle' => null, 'description' => null, 'nav' => []])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($description)<meta name="description" content="{{ $description }}">@endif
    <title>{{ $fullTitle ?? (($title ? $title.' — ' : '').'AfroLandTech') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen flex-col">
<a href="#main" class="sr-only z-[70] rounded-control bg-surface px-4 py-3 font-semibold text-brand-800 focus:not-sr-only focus:fixed focus:left-3 focus:top-3">Skip to main content</a>
<header class="border-b border-line bg-surface" data-layout="public">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
        <a href="{{ url('/') }}" class="flex items-center gap-2 text-lg font-bold text-brand-800">
            <x-alt.icon name="graduation-cap" size="1.75rem" /><span>AfroLandTech</span>
        </a>
        @if ($nav !== [])
            <nav aria-label="Main menu" class="hidden sm:block">
                <ul class="flex gap-5">@foreach ($nav as [$label, $url])<li><a class="alt-link" href="{{ \App\View\SafeUrl::href($url) ?? '#' }}">{{ $label }}</a></li>@endforeach</ul>
            </nav>
            <details class="sm:hidden">
                <summary class="flex min-h-touch cursor-pointer items-center gap-2 rounded-control border-2 border-line-strong px-3 font-semibold"><x-alt.icon name="menu" />Menu</summary>
                <nav aria-label="Main menu (phone)" class="mt-2"><ul class="space-y-2">@foreach ($nav as [$label, $url])<li><a class="alt-link" href="{{ \App\View\SafeUrl::href($url) ?? '#' }}">{{ $label }}</a></li>@endforeach</ul></nav>
            </details>
        @endif
    </div>
</header>
<main id="main" tabindex="-1" class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 focus:outline-none">{{ $slot }}</main>
<footer class="border-t border-line bg-surface">
    <div class="mx-auto max-w-6xl px-4 py-6 text-sm text-ink-muted">AfroLandTech School Management System</div>
</footer>
</body>
</html>
