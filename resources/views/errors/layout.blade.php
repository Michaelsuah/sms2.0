{{-- Friendly error layout (SEC-09, §30.3). Self-contained: no Vite assets, so it renders even when the build or the
     session is broken. Plain language, a reference number for server errors, never technical details. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') — AfroLandTech SMS</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f8fafc; color: #0f172a; line-height: 1.5; }
        main { max-width: 36rem; margin: 0 auto; padding: 4rem 1rem; }
        h1 { font-size: 1.5rem; margin: 0 0 1rem; }
        p { margin: 0 0 1rem; font-size: 1.0625rem; }
        .reference { margin-top: 1.5rem; padding: 1rem; border: 2px solid #334155; border-radius: .5rem; background: #fff; }
        .reference strong { font-family: ui-monospace, monospace; font-size: 1.125rem; letter-spacing: .05em; }
        a { color: #1d4ed8; font-weight: 600; }
        a:focus-visible { outline: 3px solid #1d4ed8; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <h1>@yield('title')</h1>
    @yield('message')
    <p><a href="{{ url('/') }}">Go to the home page</a></p>
</main>
</body>
</html>
