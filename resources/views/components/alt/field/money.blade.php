{{-- Money: amount + currency (§10.6.2 dual currency, LRD/USD). The amount is TEXT with a decimal keypad: it is never
     a float; the server parses it with App\Support\Money (Prompt 04) and validates it. This component never converts
     currencies or shows exchange rates (those are school-set records, Prompt 23).
     <x-alt.field.money name="amount" currency-name="currency" label="Amount paid" wire:model="amount" currency-model="currency" /> --}}
@props(['name', 'label', 'currencyName' => 'currency', 'currencies' => ['LRD' => 'LRD — Liberian dollar', 'USD' => 'USD — US dollar'],
        'currency' => null, 'currencyModel' => null, 'help' => 'Numbers only, for example 1500.00', 'required' => false, 'id' => null])
@php
    $id ??= str_replace(['.', '[', ']'], ['-', '-', ''], $name);
    $errorKey = $attributes->wire('model')->value() ?: $name;
    $invalid = $errors->has($errorKey) || $errors->has($currencyModel ?? $currencyName);
    $describedBy = trim(($help ? "{$id}-help " : '').($invalid ? "{$id}-error" : ''));
@endphp
<x-alt.field :id="$id" :label="$label" :help="$help" :error-key="$errors->has($errorKey) ? $errorKey : ($currencyModel ?? $currencyName)" :required="$required">
    <div class="flex gap-2" data-money>
        <label for="{{ $id }}-currency" class="sr-only">Currency for {{ $label }}</label>
        <select id="{{ $id }}-currency" name="{{ $currencyName }}" @if ($currencyModel) wire:model="{{ $currencyModel }}" @endif
                class="alt-control w-32 shrink-0" @if ($invalid) aria-invalid="true" @endif>
            @foreach ($currencies as $code => $text)
                <option value="{{ $code }}" @selected($currency === $code)>{{ $code }}</option>
            @endforeach
        </select>
        <input id="{{ $id }}" name="{{ $name }}" type="text" inputmode="decimal" autocomplete="off" pattern="[0-9]+([.][0-9]{1,2})?"
               @if ($required) required aria-required="true" @endif @if ($invalid) aria-invalid="true" @endif
               @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
               {{ $attributes->merge(['class' => 'alt-control tabular-nums']) }}>
    </div>
</x-alt.field>
