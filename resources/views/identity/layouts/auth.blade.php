{{-- Provisional identity layout (Prompt 06 task 9). Prompt 09 restyles it with the x-alt-* component library. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="alt-app-version" content="{{ config('alt.app_version') }}">
    <title>{{ $title ?? 'Sign in' }} — AfroLandTech SMS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
<main class="mx-auto w-full max-w-md px-4 py-10">
    <p class="mb-6 text-sm font-semibold uppercase tracking-wide text-slate-600">AfroLandTech SMS</p>
    @if (session('status'))
        <div role="status" class="mb-6 rounded-md border-2 border-slate-700 bg-white p-3 text-base">
            <span class="font-semibold">Note:</span> {{ session('status') }}
        </div>
    @endif
    {{ $slot }}
</main>
</body>
</html>
