{{-- Loads window.altDevice (device registration, §14.6.1) from the static file public/js/device.js: a classic script in
     <head>, before the Vite bundle, so sign-in never depends on the bundle loading. See the comment in that file. --}}
<script src="{{ asset('js/device.js') }}?v={{ rawurlencode((string) config('alt.app_version')) }}"></script>
