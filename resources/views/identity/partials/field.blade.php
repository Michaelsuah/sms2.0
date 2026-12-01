{{-- One labelled form field with its error, announced to screen readers (Prompt 06; Prompt 09: x-alt.field.input). --}}
<div class="mb-4">
    <x-alt.field.input :name="$name" :label="$label" :help="$hint ?? null" :type="$type ?? 'text'"
        wire:model="{{ $model ?? $name }}" autocomplete="{{ $autocomplete ?? 'off' }}" :inputmode="$inputmode ?? null" />
</div>
