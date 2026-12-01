{{-- Date input (native picker; works offline and on low-end Android). The value is YYYY-MM-DD. --}}
@props(['name', 'label', 'help' => null, 'required' => false, 'id' => null, 'min' => null, 'max' => null])
<x-alt.field.input :name="$name" :label="$label" type="date" :help="$help" :required="$required" :id="$id"
    :min="$min" :max="$max" {{ $attributes }} />
