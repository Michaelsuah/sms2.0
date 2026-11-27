{{-- §14.6.3: shown at the next contact of a Blocked or Revoked device. Self-contained (no session, no Livewire).
     The script clears locally cached school data; a revoked device also drops its installation ID. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>This device cannot be used — AfroLandTech SMS</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f8fafc; color: #0f172a; line-height: 1.5; }
        main { max-width: 36rem; margin: 0 auto; padding: 4rem 1rem; }
        h1 { font-size: 1.5rem; margin: 0 0 1rem; }
        p { margin: 0 0 1rem; font-size: 1.0625rem; }
        a { color: #1d4ed8; font-weight: 600; }
    </style>
</head>
<body>
<main>
    <h1>This device can no longer be used with your account</h1>
    @if ($status === 'blocked')
        <p>An administrator has blocked this device. You have been signed out and the school information saved on it has been removed. Your other devices are not affected.</p>
        <p>If you think this is a mistake, contact your school administrator.</p>
    @else
        <p>This device was removed from your account. You have been signed out and the school information saved on it has been removed.</p>
        <p><a href="{{ $loginUrl }}">Sign in again</a> to set it up as a new device, if your administrator allows it.</p>
    @endif
</main>
<script>
    (function () {
        try {
            var revoked = @json($status !== 'blocked');
            Object.keys(localStorage).forEach(function (k) {
                if (k.indexOf('alt.') === 0 && (revoked || k !== 'alt.installation_id')) { localStorage.removeItem(k); }
            });
        } catch (e) {}
    })();
</script>
</body>
</html>
