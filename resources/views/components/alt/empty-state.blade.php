{{-- Helpful empty state (§30.3: "No classes yet — add your first class"). Slot: the next action. --}}
@props(['title', 'description' => null, 'icon' => 'inbox'])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center gap-3 rounded-card border-2 border-dashed border-line px-4 py-10 text-center']) }} data-empty-state>
    <span class="flex size-12 items-center justify-center rounded-full bg-neutral-bg text-ink-muted"><x-alt.icon :name="$icon" size="1.5rem" /></span>
    <p class="text-lg font-semibold text-ink">{{ $title }}</p>
    @if ($description)<p class="max-w-prose text-base text-ink-muted">{{ $description }}</p>@endif
    @if (trim((string) $slot) !== '')<div class="mt-1">{{ $slot }}</div>@endif
</div>
