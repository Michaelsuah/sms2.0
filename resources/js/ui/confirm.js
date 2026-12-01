// Confirmations (Prompt 09, §30.4): SweetAlert2 confirms deletions, sensitive or irreversible actions, promotion,
// finalising results, approvals/rejections and important financial operations. The dialog states exactly what will
// happen. Confirming only CALLS the server action: the Livewire method or form route authorizes again on the server
// (§30.4 "no important or irreversible operation runs before both the user's confirmation and the server-side
// authorization check"). Cancelling does nothing.
//
// SweetAlert2 is loaded on first use (dynamic import), so it adds nothing to the initial page weight (§24.1). The
// build WITHOUT injected styles is used (esm.js + the stylesheet), so no <style> tag is added at run time (CSP).

let swal = null;

async function loadSwal() {
    if (swal === null) {
        const [module] = await Promise.all([import('sweetalert2/dist/sweetalert2.esm.js'), import('sweetalert2/dist/sweetalert2.min.css')]);
        swal = module.default;
    }

    return swal;
}

// SweetAlert2 renders `title`, `confirmButtonText` and `cancelButtonText` as HTML; only `titleText` and `text` are
// plain text (security review SEC9-01). Every caption is therefore passed as text or escaped: a title may contain a
// name a school typed ("Delete Grade 10<img …>?"), which must never run.
export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"'`]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;', '`': '&#96;' })[c]);
}

/** Shows the dialog; resolves true only when the person pressed the confirm button. */
export async function altAsk({ title, text, confirmText = 'Yes, continue', cancelText = 'Cancel', danger = false }) {
    const Swal = await loadSwal();
    const result = await Swal.fire({
        titleText: String(title ?? ''), // plain text (never `title`, which is HTML)
        text: String(text ?? ''), // plain text, never `html`: what the person reads is exactly what is passed in
        icon: danger ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: escapeHtml(confirmText),
        cancelButtonText: escapeHtml(cancelText),
        reverseButtons: true, // cancel first, confirm last: the same button order on every screen (§30.3)
        focusCancel: danger, // a destructive action never has the default focus
        buttonsStyling: false,
        returnFocus: true,
        customClass: {
            popup: 'alt-swal',
            confirmButton: danger ? 'alt-swal-button alt-swal-danger' : 'alt-swal-button alt-swal-primary',
            cancelButton: 'alt-swal-button alt-swal-secondary',
            actions: 'alt-swal-actions',
        },
    });

    return result.isConfirmed === true;
}

/**
 * Alpine component behind <x-alt.confirm>. Options come from data attributes (no inline script). After a "yes" it
 * either calls the Livewire action ($wire.call) or submits the enclosing form. The busy flag stops double submission.
 */
export function altConfirm() {
    return {
        busy: false,

        async run() {
            if (this.busy) return;
            const d = this.$el.dataset;
            const yes = await altAsk({
                title: d.confirmTitle,
                text: d.confirmText,
                confirmText: d.confirmYes || undefined,
                cancelText: d.confirmNo || undefined,
                danger: d.confirmDanger === '1',
            });
            if (!yes) return;

            this.busy = true;
            if (d.confirmAction) {
                try {
                    const args = d.confirmArgs ? JSON.parse(d.confirmArgs) : [];
                    await this.$wire.call(d.confirmAction, ...args);
                } finally {
                    this.busy = false;
                }
            } else {
                // A form submit navigates away: stay busy so a second click cannot submit twice (code review N4).
                const form = this.$el.closest('form');
                form?.requestSubmit ? form.requestSubmit() : form?.submit();
            }
        },
    };
}
