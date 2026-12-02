{{-- Signed-in layout for every domain (Prompt 09, §30.2). The Shell (menu, user, switch) is prepared by
     App\View\Shell\ShellComposer; this layout only displays it. Loads app.css + app.js + Livewire (which brings the
     only Alpine). Budget: ≤ 200 KB gzipped JS+CSS on first load (tests/e2e/page-weight.spec.ts). --}}
@props(['title' => null, 'shell'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="alt-app-version" content="{{ config('alt.app_version') }}">
    <title>{{ $title ? $title.' — ' : '' }}AfroLandTech SMS</title>
    {{-- Before the bundle: sign-in must never depend on the JavaScript bundle loading (device details, §14.6.1). --}}
    <x-alt.device-script />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen">
<a href="#main" class="sr-only z-[70] rounded-control bg-surface px-4 py-3 font-semibold text-brand-800 focus:not-sr-only focus:fixed focus:left-3 focus:top-3">Skip to main content</a>
<div x-data="{ nav: false }" class="min-h-screen lg:flex" data-layout="app" data-domain="{{ $shell->domain }}">
    <x-alt.nav.sidebar :shell="$shell" />
    <div class="flex min-w-0 flex-1 flex-col">
        <x-alt.nav.topbar :shell="$shell" :title="$title" />
        <main id="main" tabindex="-1" class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 focus:outline-none sm:px-6 lg:px-8" data-print="full">
            @if (session('status'))
                <x-alt.alert type="info" class="mb-6">{{ session('status') }}</x-alt.alert>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>
<x-alt.toasts />
@livewireScripts
</body>
</html>
