{{-- Page title with optional description, breadcrumbs (array of [label, url|null]) and primary actions (§30.2). --}}
@props(['title', 'description' => null, 'breadcrumbs' => []])
<div {{ $attributes->merge(['class' => 'mb-6 space-y-2']) }}>
    @if ($breadcrumbs !== [])<x-alt.breadcrumbs :items="$breadcrumbs" />@endif
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-ink sm:text-3xl">{{ $title }}</h1>
            @if ($description)<p class="mt-1 max-w-prose text-base text-ink-muted">{{ $description }}</p>@endif
        </div>
        @isset($actions)<div class="flex flex-wrap gap-2" data-print="hide">{{ $actions }}</div>@endisset
    </div>
</div>
