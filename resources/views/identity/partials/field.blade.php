{{-- One labelled form field with its error, announced to screen readers. --}}
@php($errorId = $name.'-error')
<div class="mb-4">
    <label for="{{ $name }}" class="mb-1 block text-base font-medium">{{ $label }}</label>
    @isset($hint)<p id="{{ $name }}-hint" class="mb-1 text-sm text-slate-700">{{ $hint }}</p>@endisset
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" wire:model="{{ $model ?? $name }}"
           autocomplete="{{ $autocomplete ?? 'off' }}" @isset($inputmode) inputmode="{{ $inputmode }}" @endisset
           @error($model ?? $name) aria-invalid="true" aria-describedby="{{ $errorId }}" @enderror
           class="block w-full rounded-md border-2 border-slate-500 bg-white px-3 py-2 text-base focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800">
    @error($model ?? $name)<p id="{{ $errorId }}" class="mt-1 text-sm font-semibold text-red-800">Problem: {{ $message }}</p>@enderror
</div>
