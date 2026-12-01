{{-- Rendered by App\View\Components\Alt\Icon. The paths are the trusted, vendored Lucide markup (never user input). --}}
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
     width="{{ $size }}" height="{{ $size }}" focusable="false" data-icon="{{ $name }}"
     @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif
     {{ $attributes->merge(['class' => 'inline-block shrink-0']) }}>@if ($label)<title>{{ $label }}</title>@endif{!! $paths !!}</svg>
