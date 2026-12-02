{{-- Sign-in, two-step login and password pages (Prompt 06 screens restyled in Prompt 09). Centred card, readable on a
     360px phone; no navigation. --}}
@props(['title' => 'Sign in', 'domainLabel' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="alt-app-version" content="{{ config('alt.app_version') }}">
    <title>{{ $title }} — AfroLandTech SMS</title>
    {{-- Before the bundle: sign-in must never depend on the JavaScript bundle loading (device details, §14.6.1). --}}
    <x-alt.device-script />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen">
<div class="flex min-h-screen flex-col items-center px-4 py-8 sm:justify-center sm:py-12" data-layout="auth">
    <div class="mb-6 flex items-center gap-2 text-brand-800">
        <x-alt.icon name="graduation-cap" size="2rem" />
        <p class="text-lg font-bold">AfroLandTech SMS @if ($domainLabel)<span class="block text-sm font-medium text-ink-muted">{{ $domainLabel }}</span>@endif</p>
    </div>
    <main id="main" class="w-full max-w-md rounded-card border border-line bg-surface p-5 shadow-card sm:p-8">
        @if (session('status'))
            <x-alt.alert type="info" class="mb-6">{{ session('status') }}</x-alt.alert>
        @endif
        {{ $slot }}
    </main>
</div>
<x-alt.toasts />
@livewireScripts
</body>
</html>
