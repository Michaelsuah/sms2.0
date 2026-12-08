{{-- The searchable list alternative to the map (§8.8.1): the same schools, as text, paginated on the server. --}}
@props(['rows', 'platform' => false])
<section aria-labelledby="list-heading" class="flex flex-col gap-2" data-school-list>
    <h2 id="list-heading" class="text-lg font-semibold">List of schools <span class="text-base font-normal text-ink-muted">({{ $rows->total() }})</span></h2>
    <div class="overflow-x-auto rounded-card border border-line" tabindex="0" role="region" aria-labelledby="list-heading">
        <table class="w-full text-left text-sm">
            <thead class="bg-neutral-bg"><tr>
                <th scope="col" class="px-3 py-2">School</th><th scope="col" class="px-3 py-2">County / district</th><th scope="col" class="px-3 py-2">Category</th>
                @if ($platform)<th scope="col" class="px-3 py-2">Location</th><th scope="col" class="px-3 py-2">Status</th>@endif
            </tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-line" wire:key="row-{{ $row->id }}">
                        <td class="px-3 py-2">
                            @if ($platform && $row->kind === 'school')
                                <a class="alt-link" href="{{ route('platform.console.school.location', ['code' => $row->id]) }}">{{ $row->name }}</a>
                            @else
                                {{ $row->name }}
                            @endif
                            <span class="block text-ink-muted">{{ $row->id }}</span>
                        </td>
                        <td class="px-3 py-2">{{ $row->county_name }} / {{ $row->district_name }}</td>
                        <td class="px-3 py-2">{{ $row->category_name }}</td>
                        @if ($platform)
                            <td class="px-3 py-2">
                                @if ($row->latitude === null)
                                    <x-alt.badge status="neutral">No location</x-alt.badge>
                                @elseif ($row->verification === 'verified')
                                    <x-alt.badge status="success">Verified</x-alt.badge>
                                @else
                                    <x-alt.badge status="warning">Not verified yet</x-alt.badge>
                                @endif
                                @if ($row->correction_pending) <span class="block text-ink-muted">Correction waiting</span> @endif
                            </td>
                            <td class="px-3 py-2">{{ $row->kind === 'school' ? ucfirst(str_replace('_', ' ', (string) $row->tenant_status)) : 'Onboarding: '.$row->onboarding }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td class="px-3 py-4 text-ink-muted" colspan="5">No schools match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $rows->links('components.alt.pagination', ['livewire' => true]) }}
</section>
