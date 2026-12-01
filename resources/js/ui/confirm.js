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

/** Shows the dialog; resolves true only when the person pressed the confirm button. */
export async function altAsk({ title, text, confirmText = 'Yes, continue', cancelText = 'Cancel', danger = false }) {
    const Swal = await loadSwal();
    const result = await Swal.fire({
        title,
        text, // text, never html: what the person reads is exactly what is passed in
        icon: danger ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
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
            try {
                if (d.confirmAction) {
                    const args = d.confirmArgs ? JSON.parse(d.confirmArgs) : [];
                    await this.$wire.call(d.confirmAction, ...args);
                } else {
                    const form = this.$el.closest('form');
                    form?.requestSubmit ? form.requestSubmit() : form?.submit();
                }
            } finally {
                this.busy = false;
            }
        },
    };
}
