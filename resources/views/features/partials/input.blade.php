<label class="block text-sm font-medium" for="{{ $id }}">{{ $label }}</label>
<input id="{{ $id }}" type="{{ $type ?? 'text' }}" wire:model="{{ $model }}" class="mb-2 block w-full rounded-md border-2 border-slate-500 bg-white px-2 py-1 text-base" @isset($placeholder) placeholder="{{ $placeholder }}" @endisset>
