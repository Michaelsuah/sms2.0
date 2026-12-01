{{-- Toast stack (§30.4 routine saves and submissions; Q-112 own Toastr-style toast). One per layout. Listens for the
     window event "alt-toast" (Livewire $this->dispatch('alt-toast', ...) or window.altToast.success(...)) and shows a
     toast flashed in the session under "alt.toast" after a redirect. Text only, never HTML. --}}
@php($flashed = collect([session('alt.toast')])->filter(fn ($t) => is_array($t))->values()->all())
<div x-data="altToasts(@js($flashed))" x-on:alt-toast.window="add($event.detail)"
     class="pointer-events-none fixed inset-x-0 top-0 z-[60] flex flex-col items-center gap-2 p-3 sm:inset-x-auto sm:right-0 sm:items-end sm:p-4"
     data-print="hide" data-toasts>
    <div aria-live="polite" aria-atomic="false" class="contents">
        <template x-for="toast in toasts" x-bind:key="toast.id">
            <div x-bind:role="isUrgent(toast) ? 'alert' : 'status'" x-on:mouseenter="pause(toast.id)" x-on:mouseleave="resume(toast.id)"
                 x-on:focusin="pause(toast.id)" x-on:focusout="resume(toast.id)" x-bind:data-toast="toast.type"
                 class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-card border-l-4 bg-surface p-4 shadow-overlay"
                 x-bind:class="{
                    'border-success-line': toast.type === 'success', 'border-info-line': toast.type === 'info',
                    'border-warning-line': toast.type === 'warning', 'border-danger-line': toast.type === 'error' }">
                <span x-bind:class="{ 'text-success-fg': toast.type === 'success', 'text-info-fg': toast.type === 'info',
                        'text-warning-fg': toast.type === 'warning', 'text-danger-fg': toast.type === 'error' }">
                    <x-alt.icon name="circle-check" size="1.5rem" x-show="toast.type === 'success'" />
                    <x-alt.icon name="info" size="1.5rem" x-show="toast.type === 'info'" />
                    <x-alt.icon name="triangle-alert" size="1.5rem" x-show="toast.type === 'warning'" />
                    <x-alt.icon name="circle-alert" size="1.5rem" x-show="toast.type === 'error'" />
                </span>
                <div class="min-w-0 flex-1 text-base">
                    <p class="font-semibold text-ink" x-text="toast.title || label(toast)"></p>
                    <p class="text-ink" x-text="toast.message"></p>
                </div>
                <button type="button" x-on:click="dismiss(toast.id)" class="flex size-11 shrink-0 items-center justify-center rounded-control text-ink-muted hover:bg-neutral-bg">
                    <x-alt.icon name="x" label="Dismiss message" />
                </button>
            </div>
        </template>
    </div>
</div>
