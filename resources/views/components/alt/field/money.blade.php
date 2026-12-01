{{-- Money: amount + currency (§10.6.2 dual currency, FIN-03 per-currency scale). The amount is TEXT with a decimal keypad: it is never
     a float; the server parses it with App\Support\Money (Prompt 04) and validates it. This component never converts
     currencies or shows exchange rates (those are school-set records, Prompt 23).
     <x-alt.field.money name="amount" currency-name="currency" label="Amount paid" wire:model="amount" currency-model="currency" /> --}}
@props(['name', 'label', 'currencyName' => 'currency', 'currencies' => null, 'scale' => null,
        'currency' => null, 'currencyModel' => null, 'help' => null, 'required' => false, 'id' => null])
@php
    // Currencies come from the platform list (config alt.money.currencies, §10.6.2) unless the screen passes the
    // school's accepted currencies; the number of decimals is the school's scale when given, else the platform's.
    $currencies ??= collect((array) config('alt.money.currencies'))->map(fn ($c, $code) => $code.' — '.($c['name'] ?? $code))->all();
    $scale = (int) ($scale ?? (config('alt.money.currencies.'.($currency ?? array_key_first($currencies)).'.scale') ?? 2));
    $pattern = $scale > 0 ? '[0-9]+([.][0-9]{1,'.$scale.'})?' : '[0-9]+';
    $help ??= 'Numbers only, for example 1500'.($scale > 0 ? '.'.str_repeat('0', $scale) : '');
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
        <input id="{{ $id }}" name="{{ $name }}" type="text" inputmode="decimal" autocomplete="off" pattern="{{ $pattern }}" data-scale="{{ $scale }}"
               @if ($required) required aria-required="true" @endif @if ($invalid) aria-invalid="true" @endif
               @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
               {{ $attributes->merge(['class' => 'alt-control tabular-nums']) }}>
    </div>
</x-alt.field>
