{{-- Provisional layout of the feature-management screens (Prompt 08; restyled by the Prompt 09 component library). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? 'Features' }} — AfroLandTech SMS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
<main class="mx-auto w-full max-w-6xl px-4 py-8">
    <p class="mb-4 text-sm font-semibold uppercase tracking-wide text-slate-600">AfroLandTech SMS</p>
    @if (auth('platform')->check())
        <nav aria-label="Feature management" class="mb-6">
            <ul class="flex flex-wrap gap-4 text-base">
                <li><a class="font-semibold text-blue-800 underline" href="{{ route('platform.home') }}">Home</a></li>
                <li><a class="font-semibold text-blue-800 underline" href="{{ route('platform.features.catalog') }}">Catalog</a></li>
                <li><a class="font-semibold text-blue-800 underline" href="{{ route('platform.features.schools') }}">Schools</a></li>
                <li><a class="font-semibold text-blue-800 underline" href="{{ route('platform.features.bulk') }}">Bulk</a></li>
                <li><a class="font-semibold text-blue-800 underline" href="{{ route('platform.features.history') }}">History and requests</a></li>
                <li><a class="font-semibold text-blue-800 underline" href="{{ route('platform.features.plans') }}">Plans</a></li>
            </ul>
        </nav>
    @elseif (auth('school')->check())
        <nav aria-label="Main" class="mb-6"><a class="font-semibold text-blue-800 underline" href="{{ route('school.home') }}">Home</a></nav>
    @endif
    {{ $slot }}
</main>
</body>
</html>
