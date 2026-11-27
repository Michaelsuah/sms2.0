// Device registration on the client (Prompt 06, §14.6.1, AUT-04). Creates a random installation identifier once and
// keeps it in local storage. It is NOT a secret and never a credential: no password, token or code is ever stored in
// browser storage. Uses getRandomValues (available outside secure contexts) to build a UUID v4.
const KEY = 'alt.installation_id';
const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

function uuidV4() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

function storage() {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

export const altDevice = {
    id() {
        const store = storage();
        let id = store?.getItem(KEY) ?? null;
        if (!id || !UUID_V4.test(id)) {
            id = uuidV4();
            store?.setItem(KEY, id);
        }
        return id;
    },
    mode() {
        return window.matchMedia?.('(display-mode: standalone)').matches ? 'pwa' : 'browser';
    },
    appVersion() {
        return document.querySelector('meta[name="alt-app-version"]')?.content ?? null;
    },
    // §14.6.3: a blocked or revoked device clears locally cached school data; a revoked one also drops its ID so it
    // registers as a new installation.
    clear(revoked) {
        const store = storage();
        if (!store) return;
        Object.keys(store).filter((k) => k.startsWith('alt.') && (revoked || k !== KEY)).forEach((k) => store.removeItem(k));
    },
};

window.altDevice = altDevice;
window.addEventListener('alt-device-reset', () => altDevice.clear(true));
