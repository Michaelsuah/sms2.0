<div>
    <x-alt.page-header title="School onboarding" description="Each new school starts as an onboarding record. Another administrator approves it, then the school is set up with its own database (§8.5)." />
    @if ($canCreate)
        <div class="mb-4"><x-alt.button :href="route('platform.onboarding.create')" icon="plus">New onboarding record</x-alt.button></div>
    @endif
    <livewire:onboarding.records-table />
</div>
