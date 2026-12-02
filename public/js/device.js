// Device registration on the client (Prompt 06, §14.6.1, AUT-04): the ONE source of window.altDevice.
//
// A plain static file (not part of the Vite bundle), loaded by <x-alt.device-script /> as a classic script in <head>,
// before the bundle. So the sign-in form can always read the installation ID, even when the JavaScript bundle cannot
// load (page opened as localhost instead of 127.0.0.1, Vite dev server stopped, a stale public/hot file, a flaky
// connection). Before this, the ID came only from the bundle, and any of those produced "Your browser did not send
// its device details". Same origin and not inline, so it also fits a future Content-Security-Policy.
//
// The installation identifier is random, created once and kept in local storage. It is NOT a secret and never a
// credential: no password, token or code is ever stored in browser storage. getRandomValues works outside secure
// contexts. If local storage is unavailable, one ID is kept for the page.
(function () {
    if (window.altDevice) { return; }
    var KEY = 'alt.installation_id';
    var UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
    var pageId = null;

    function uuidV4() {
        var b = window.crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 0x0f) | 0x40;
        b[8] = (b[8] & 0x3f) | 0x80;
        var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
        return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
    }

    function storage() {
        try { return window.localStorage; } catch (e) { return null; }
    }

    window.altDevice = {
        id: function () {
            var store = storage();
            var id = null;
            // When storage refuses to keep the ID (private mode, quota 0), the page keeps one stable ID (review F1).
            try { id = (store && store.getItem(KEY)) || pageId; } catch (e) { id = pageId; }
            if (!id || !UUID_V4.test(id)) {
                id = uuidV4();
                pageId = id;
                try { if (store) { store.setItem(KEY, id); } } catch (e) { /* private mode: keep the page ID */ }
            }
            return id;
        },
        mode: function () {
            return window.matchMedia && window.matchMedia('(display-mode: standalone)').matches ? 'pwa' : 'browser';
        },
        appVersion: function () {
            var meta = document.querySelector('meta[name="alt-app-version"]');
            return meta ? meta.content : null;
        },
        // §14.6.3: a blocked or revoked device clears locally cached school data; a revoked one also drops its ID so it
        // registers as a new installation.
        clear: function (revoked) {
            var store = storage();
            if (!store) { return; }
            Object.keys(store).filter(function (k) { return k.indexOf('alt.') === 0 && (revoked || k !== KEY); })
                .forEach(function (k) { store.removeItem(k); });
        }
    };

    window.addEventListener('alt-device-reset', function () { window.altDevice.clear(true); });
})();
