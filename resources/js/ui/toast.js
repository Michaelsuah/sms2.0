// Toast messages (Prompt 09, §30.4 "brief success, error, warning and information messages").
// AfroLandTech's own Toastr-style toast, decision Q-112: the toastr package needs jQuery, which D-06 forbids, so this
// keeps Toastr's conventions (four types, a corner stack, auto-dismiss, close button, a small JS API) on the Alpine
// bundled with Livewire, with no extra dependency.
//
// Ways to raise a toast:
//   - PHP (Livewire):   $this->dispatch('alt-toast', type: 'success', message: 'Saved.');   (App\Livewire\Ui\Toasts)
//   - after a redirect: session()->flash('alt.toast', ['type' => 'success', 'message' => 'Saved.']);
//   - JavaScript:       window.altToast.success('Saved.');
// Text only: messages are inserted with x-text, never as HTML.

export const TOAST_TYPES = ['success', 'info', 'warning', 'error'];

// Errors stay until dismissed (code review N5, WCAG 2.2.1): a problem message must not vanish before it is read.
const DURATION = { success: 5000, info: 6000, warning: 10000, error: null };
const MAX_VISIBLE = 4;

export function normaliseToast(detail) {
    const raw = Array.isArray(detail) ? detail[0] : detail;
    const type = TOAST_TYPES.includes(raw?.type) ? raw.type : 'info';
    const message = typeof raw?.message === 'string' ? raw.message.slice(0, 300) : '';
    const title = typeof raw?.title === 'string' ? raw.title.slice(0, 80) : '';

    return message === '' ? null : { type, message, title };
}

let counter = 0;

export function altToasts(initial = []) {
    return {
        toasts: [],
        timers: {},

        init() {
            initial.forEach((t) => this.add(t));
        },

        add(detail) {
            const toast = normaliseToast(detail);
            if (toast === null) return;
            toast.id = ++counter;
            this.toasts.push(toast);
            while (this.toasts.length > MAX_VISIBLE) this.dismiss(this.toasts[0].id);
            this.start(toast);
        },

        start(toast) {
            if (DURATION[toast.type] === null) return;
            this.timers[toast.id] = setTimeout(() => this.dismiss(toast.id), DURATION[toast.type]);
        },

        // Pause while the pointer or keyboard focus is on a toast, so it can be read (WCAG 2.2.1).
        pause(id) {
            clearTimeout(this.timers[id]);
        },

        resume(id) {
            const toast = this.toasts.find((t) => t.id === id);
            if (toast) this.start(toast);
        },

        dismiss(id) {
            clearTimeout(this.timers[id]);
            delete this.timers[id];
            this.toasts = this.toasts.filter((t) => t.id !== id);
        },

        isUrgent(toast) {
            return toast.type === 'error' || toast.type === 'warning';
        },

        label(toast) {
            return { success: 'Success', info: 'Information', warning: 'Needs attention', error: 'Problem' }[toast.type];
        },
    };
}

export const altToast = Object.fromEntries(
    TOAST_TYPES.map((type) => [type, (message, title = '') => window.dispatchEvent(new CustomEvent('alt-toast', { detail: { type, message, title } }))]),
);
