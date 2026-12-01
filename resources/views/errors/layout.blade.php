{{-- Friendly error layout (SEC-09, §30.3; restyled in Prompt 09 with the AfroLandTech tokens). Self-contained: no
     Vite assets, no session, no script, so it renders even when the build or the session is broken. Plain language;
     a reference number only for server errors, which are the ones written to the log (Prompt 04: client errors
     carry no reference). Never technical details. Colours are the token values of resources/css/app.css. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') — AfroLandTech SMS</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f6f7f9; color: #0f172a; line-height: 1.6; font-size: 1rem; }
        main { max-width: 36rem; margin: 0 auto; padding: 3rem 1rem; }
        .brand { display: flex; align-items: center; gap: .5rem; color: #0f4551; font-weight: 700; margin-bottom: 1.5rem; }
        .card { background: #fff; border: 1px solid #cbd5e1; border-radius: .75rem; padding: 1.5rem; box-shadow: 0 1px 3px rgb(15 23 42 / .08); }
        .icon { color: #115563; }
        h1 { font-size: 1.5rem; margin: .5rem 0 1rem; }
        p { margin: 0 0 1rem; font-size: 1.0625rem; }
        .reference { margin-top: 1.5rem; padding: 1rem; border: 2px solid #64748b; border-radius: .5rem; background: #f1f5f9; }
        .reference strong { font-family: ui-monospace, monospace; font-size: 1.125rem; letter-spacing: .05em; }
        a.button { display: inline-flex; align-items: center; min-height: 2.75rem; padding: .5rem 1rem; border-radius: .5rem; background: #115563; color: #fff; font-weight: 600; text-decoration: none; }
        a.button:hover { background: #0f4551; }
        a:focus-visible { outline: 3px solid #115563; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <p class="brand"><x-alt.icon name="graduation-cap" size="1.75rem" /> AfroLandTech SMS</p>
    <div class="card" data-error-page>
        <span class="icon"><x-alt.icon :name="trim($__env->yieldContent('icon')) ?: 'circle-alert'" size="2.5rem" /></span>
        <h1>@yield('title')</h1>
        @yield('message')
        <p><a class="button" href="{{ url('/') }}">Go to the home page</a></p>
    </div>
</main>
</body>
</html>
