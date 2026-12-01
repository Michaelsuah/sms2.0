{{-- Developer-only placeholder (Prompt 09 task 4). Rendered only when alt.ui.dev_placeholders is on (local); the
     label says plainly that it does not work yet. --}}
@props(['prompt', 'description' => '', 'icon' => 'layout-dashboard'])
<div class="flex items-start gap-3 rounded-control border-2 border-dashed border-warning-line bg-warning-bg p-3" data-coming-in="{{ $prompt }}">
    <x-alt.icon :name="$icon" size="1.5rem" class="mt-0.5 text-warning-fg" />
    <div>
        <x-alt.badge status="warning" icon="clock">Coming in Prompt {{ str_pad((string) $prompt, 2, '0', STR_PAD_LEFT) }}</x-alt.badge>
        <p class="mt-1 text-sm text-ink">{{ $description }}</p>
        <p class="text-sm text-ink-muted">Developer preview only. Not shown to users.</p>
    </div>
</div>
