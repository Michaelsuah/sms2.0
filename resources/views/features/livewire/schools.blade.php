<div>
    <h1 class="mb-2 text-2xl font-semibold">School features</h1>
    @include('features::partials.input', ['id' => 'search', 'label' => 'Find a school by key', 'model' => 'search'])
    <table class="w-full border-collapse bg-white text-sm">
        <caption class="sr-only">Schools</caption>
        <thead><tr class="border-b-2 border-slate-700 text-left"><th scope="col" class="p-2">School</th><th scope="col" class="p-2">Status</th><th scope="col" class="p-2">Plan</th><th scope="col" class="p-2">Active features</th></tr></thead>
        <tbody>
        @foreach ($tenants as $t)
            <tr class="border-b border-slate-300">
                <td class="p-2"><a class="font-semibold text-blue-800 underline" href="{{ route('platform.features.school', ['school' => $t->key]) }}">{{ $t->key }}</a>@if ($t->school_code) ({{ $t->school_code }})@endif</td>
                <td class="p-2">{{ $t->status->value }}</td>
                <td class="p-2">{{ $t->plan_ref ?? '—' }}</td>
                <td class="p-2">{{ $active[$t->id] ?? 0 }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
