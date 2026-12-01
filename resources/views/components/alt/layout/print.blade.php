{{-- Print layout for reports and lists (§30.5 print-friendly pages). Black on white, no navigation, A4-friendly
     margins. No script and no inline styles (CSP). Official documents use the PDF pipeline (Prompt 27). --}}
@props(['title', 'subtitle' => null, 'generatedAt' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} — AfroLandTech SMS</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-white">
<main id="main" class="mx-auto max-w-4xl px-4 py-6 print:p-0" data-layout="print">
    <header class="mb-6 border-b-2 border-ink pb-3">
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
        @if ($subtitle)<p class="text-base">{{ $subtitle }}</p>@endif
        @if ($generatedAt)<p class="text-sm text-ink-muted">Printed {{ $generatedAt }}</p>@endif
    </header>
    {{ $slot }}
    <p class="mt-8 text-sm text-ink-muted" data-print="hide">To print, use your browser's Print command (Ctrl+P, or Share → Print on a phone).</p>
</main>
</body>
</html>
