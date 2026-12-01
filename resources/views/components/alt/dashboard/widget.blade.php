{{-- One dashboard widget frame (§30.2). Receives a widget definition that DashboardBuilder already authorized; it
     renders it and decides nothing. Livewire widgets load lazily and authorize themselves again. --}}
@props(['widget'])
@php($span = ['sm' => '', 'md' => '', 'lg' => 'md:col-span-2'][$widget->size] ?? '')
<x-alt.card :title="$widget->title" class="{{ $span }} flex flex-col" data-widget="{{ $widget->key }}" :data-placeholder="$widget->isPlaceholder() ? 'true' : null">
    @if ($widget->isPlaceholder())
        <x-alt.dashboard.placeholder :prompt="$widget->comingInPrompt" :description="$widget->description" :icon="$widget->icon" />
    @elseif (str_starts_with((string) $widget->view, 'livewire:'))
        @livewire(substr((string) $widget->view, 9), [], key('widget-'.$widget->key))
    @else
        @include($widget->view, ['widget' => $widget])
    @endif
</x-alt.card>
