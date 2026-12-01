// AfroLandTech UI behaviour (Prompt 09, §30.1). Registers small Alpine components on the Alpine that Livewire
// bundles; a second Alpine is never loaded (D-06). Everything is a named Alpine.data component so views use Alpine
// directives only and no inline event handlers (CSP-friendly, §18).
import { altConfirm, altAsk } from './confirm';
import { altToast, altToasts } from './toast';

/** Searchable select for long lists (§30.3), an ARIA 1.2 combobox with a listbox popup. */
export function altCombobox({ options = [], value = null, name = '' } = {}) {
    return {
        options,
        value,
        name,
        query: '',
        open: false,
        active: 0,

        init() {
            const current = this.options.find((o) => String(o.value) === String(this.value));
            this.query = current ? current.label : '';
        },

        get filtered() {
            const q = this.query.trim().toLowerCase();
            const selected = this.options.find((o) => String(o.value) === String(this.value));
            if (q === '' || (selected && selected.label.toLowerCase() === q)) return this.options;

            return this.options.filter((o) => o.label.toLowerCase().includes(q));
        },

        show() {
            this.open = true;
            this.active = Math.max(0, this.filtered.findIndex((o) => String(o.value) === String(this.value)));
        },

        move(step) {
            if (!this.open) return this.show();
            const n = this.filtered.length;
            if (n === 0) return;
            this.active = (this.active + step + n) % n;
            this.$nextTick(() => this.$refs.listbox?.querySelector(`[data-index="${this.active}"]`)?.scrollIntoView({ block: 'nearest' }));
        },

        choose(option) {
            if (!option) return;
            this.value = option.value;
            this.query = option.label;
            this.open = false;
            this.$dispatch('alt-select', { name: this.name, value: option.value });
        },

        chooseActive() {
            if (this.open) this.choose(this.filtered[this.active]);
        },

        close() {
            this.open = false;
            const current = this.options.find((o) => String(o.value) === String(this.value));
            this.query = current ? current.label : '';
        },

        optionId(index) {
            return `${this.$id('alt-combobox')}-option-${index}`;
        },
    };
}

/** Tabs with arrow-key navigation (WAI-ARIA tabs pattern, automatic activation). */
export function altTabs({ selected = 0 } = {}) {
    return {
        selected,

        tabs() {
            return [...this.$el.querySelectorAll('[role="tab"]')];
        },

        select(index) {
            this.selected = index;
        },

        key(event) {
            const tabs = this.tabs();
            const index = tabs.indexOf(event.target);
            const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            const target = (next + tabs.length) % tabs.length;
            this.select(target);
            tabs[target].focus();
        },
    };
}

/** Data-table keyboard support: arrow keys move between rows, Home/End jump (§30.5 keyboard navigation). */
export function altTableKeys() {
    return {
        rows() {
            return [...this.$el.querySelectorAll('[data-table-row]')];
        },

        key(event) {
            const rows = this.rows();
            const index = rows.indexOf(document.activeElement?.closest('[data-table-row]'));
            if (index === -1) return;
            const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: rows.length - 1 }[event.key];
            if (next === undefined || next < 0 || next >= rows.length) return;
            event.preventDefault();
            // Roving tabindex: only the current row is in the Tab order.
            rows.forEach((row) => row.setAttribute('tabindex', '-1'));
            rows[next].setAttribute('tabindex', '0');
            rows[next].focus();
        },
    };
}

export function registerAltUi(Alpine) {
    Alpine.data('altToasts', altToasts);
    Alpine.data('altConfirm', altConfirm);
    Alpine.data('altCombobox', altCombobox);
    Alpine.data('altTabs', altTabs);
    Alpine.data('altTableKeys', altTableKeys);
}

window.altToast = altToast;
window.altAsk = altAsk;

if (window.Alpine) {
    registerAltUi(window.Alpine);
} else {
    document.addEventListener('alpine:init', () => registerAltUi(window.Alpine));
}
