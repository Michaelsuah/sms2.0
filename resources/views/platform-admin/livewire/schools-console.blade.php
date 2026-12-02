<div>
    <x-alt.page-header title="Platform console" description="Schools on AfroLandTech. Figures are platform-level totals; no school's records are shown here (§8.5)." />
    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" data-console-totals>
        <x-alt.stat-card label="Schools on the platform" :value="number_format($totals['schools'])" icon="school" />
        <x-alt.stat-card label="Estimated enrolment" :value="number_format($totals['estimated_enrolment'])" icon="users" hint="Planning estimates from onboarding, not enrolled students" />
        @include('platform-admin::partials.later', ['label' => 'Active students', 'prompt' => 37])
        @include('platform-admin::partials.later', ['label' => 'App installations (PWA)', 'prompt' => 30])
        @include('platform-admin::partials.later', ['label' => 'SMS used', 'prompt' => 18])
    </div>

    <x-alt.card title="Schools" class="mb-6">
        <p class="mb-3 text-sm text-ink-muted">Filter by subscription status is added with subscription billing (Prompt 26).</p>
        <livewire:platform-admin.schools-table />
    </x-alt.card>

    <x-alt.card title="By county and district">
        @if ($totals['by_area'] === [])
            <x-alt.empty-state title="No schools on the platform yet" description="Onboard the first school to see totals here." icon="school" />
        @else
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm" data-area-totals>
                    <caption class="sr-only">Schools and estimated enrolment by county and district</caption>
                    <thead><tr class="border-b-2 border-line-strong text-left"><th scope="col" class="p-2">County</th><th scope="col" class="p-2">District</th><th scope="col" class="p-2 text-right">Schools</th><th scope="col" class="p-2 text-right">Estimated enrolment</th></tr></thead>
                    <tbody>
                    @foreach ($totals['by_area'] as $row)
                        <tr class="border-b border-line"><td class="p-2">{{ $row['county'] }}</td><td class="p-2">{{ $row['district'] }}</td>
                            <td class="p-2 text-right tabular-nums">{{ number_format($row['schools']) }}</td><td class="p-2 text-right tabular-nums">{{ number_format($row['estimated_enrolment']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-alt.card>
</div>
