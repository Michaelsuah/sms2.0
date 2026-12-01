<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">School features</h1>
    @include('features::partials.input', ['id' => 'search', 'label' => 'Find a school by key', 'model' => 'search'])
    <table class="w-full border-collapse bg-surface text-sm">
        <caption class="sr-only">Schools</caption>
        <thead><tr class="border-b-2 border-line-strong bg-neutral-bg text-left"><th scope="col" class="p-2">School</th><th scope="col" class="p-2">Status</th><th scope="col" class="p-2">Plan</th><th scope="col" class="p-2">Active features</th></tr></thead>
        <tbody>
        @foreach ($tenants as $t)
            <tr class="border-b border-line">
                <td class="p-2"><a class="alt-link" href="{{ route('platform.features.school', ['school' => $t->key]) }}">{{ $t->key }}</a>@if ($t->school_code) ({{ $t->school_code }})@endif</td>
                <td class="p-2">{{ $t->status->value }}</td>
                <td class="p-2">{{ $t->plan_ref ?? '—' }}</td>
                <td class="p-2">{{ $active[$t->id] ?? 0 }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
