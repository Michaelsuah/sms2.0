// Device registration on the client (Prompt 06, §14.6.1, AUT-04).
//
// The implementation lives in ONE place: the static file public/js/device.js, loaded by <x-alt.device-script />,
// which every page that loads this bundle includes in <head>, before the bundle. It must not depend on this bundle:
// when the bundle cannot load (localhost vs 127.0.0.1, the Vite dev server stopped, a stale public/hot file), the
// sign-in form still sends the installation ID. This module only re-exports it for code inside the bundle.
export const altDevice = window.altDevice;
