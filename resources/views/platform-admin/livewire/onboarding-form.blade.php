<div>
    <x-alt.page-header :title="$reference ? 'Change onboarding record '.$reference : 'New onboarding record'"
        description="Fields marked required must be filled before the record can be sent for approval. You can save a draft at any time." />
    @include('platform-admin::partials.messages')
    <form wire:submit="save" class="flex flex-col gap-6" novalidate>
        <x-alt.card title="The school">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-alt.field.input name="school_name" label="Official school name" wire:model="school_name" required help="For example: Gbarnga Mission Junior High School" />
                <x-alt.field.select name="category_id" label="School category" wire:model="category_id" :options="$options['categories']" required />
                <x-alt.field.select name="county_id" label="County" wire:model.live="county_id" :options="$options['counties']" required />
                <x-alt.field.select name="district_id" label="District" wire:model="district_id" :options="$options['districts']" required
                    :placeholder="$county_id === '' ? 'Choose the county first' : 'Choose one'" help="Only active districts of the chosen county are listed." />
            </div>
            <div class="mt-4">
                <x-alt.field.choice-group name="level_ids" label="Levels the school offers" type="checkbox" wire:model="level_ids" :options="$options['levels']" :selected="$level_ids" required help="Choose one or more." />
            </div>
        </x-alt.card>

        <x-alt.card title="Location" description="The location stays “Pending” until AfroLandTech verifies it (School Network Map).">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-3"><x-alt.field.input name="address" label="Address or community" wire:model="address" required /></div>
            </div>
            {{-- Prompt 14 (§8.8.2): device location, a pin, or typed coordinates; optional here. Works without the map. --}}
            <div class="mt-4">@include('mapping::partials.picker', ['styleUrl' => $styleUrl, 'methodField' => 'location_method', 'accuracyField' => 'location_accuracy_m'])</div>
        </x-alt.card>

        <x-alt.card title="Planning">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-alt.field.input name="estimated_enrolment" label="Estimated enrolment" type="number" wire:model="estimated_enrolment" required
                    help="A planning estimate only. It is not the enrolled count and not what the school is billed for." />
                <x-alt.field.select name="operating_currency" label="Operating currency" wire:model="operating_currency" :options="['LRD' => 'Liberian dollars (LRD)', 'USD' => 'US dollars (USD)']" required
                    help="Both currencies stay available to the school." />
                <x-alt.field.select name="plan_key" label="Plan" wire:model="plan_key" :options="$options['plans']" placeholder="No plan yet" help="Base features are always included." />
            </div>
        </x-alt.card>

        @if ($showContacts)
            <x-alt.card title="Principal" description="Personal contact data. Only staff with contact access can see it.">
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-alt.field.input name="principal_name" label="Principal's full name" wire:model="principal_name" required />
                    <x-alt.field.input name="principal_phone" label="Principal's phone" type="tel" wire:model="principal_phone" help="Phone or email is required." />
                    <x-alt.field.input name="principal_email" label="Principal's email" type="email" wire:model="principal_email" />
                </div>
            </x-alt.card>
            <x-alt.card title="First School Administrator" description="This person receives an invitation by email when the school is set up, and must set up two-step login.">
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-alt.field.input name="admin_name" label="Full name" wire:model="admin_name" required />
                    <x-alt.field.input name="admin_email" label="Email" type="email" wire:model="admin_email" required />
                    <x-alt.field.input name="admin_phone" label="Phone (optional)" type="tel" wire:model="admin_phone" />
                </div>
            </x-alt.card>
            <x-alt.card title="Photos (optional)" description="Stored privately. Only staff with contact access can open them.">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-alt.field.file name="principalPhoto" label="Principal photo" wire:model="principalPhoto" :accept="['jpg', 'png', 'webp']" :max-kb="2048" />
                    <x-alt.field.file name="schoolPhoto" label="School photo" wire:model="schoolPhoto" :accept="['jpg', 'png', 'webp']" :max-kb="2048" />
                </div>
            </x-alt.card>
        @else
            <x-alt.alert type="info">Contacts and photos are hidden because you do not have contact access. Saving keeps them as they are.</x-alt.alert>
        @endif

        <div class="flex flex-wrap gap-3">
            <x-alt.button type="submit" icon="check">Save draft</x-alt.button>
            <x-alt.button variant="secondary" :href="$reference ? route('platform.onboarding.show', ['reference' => $reference]) : route('platform.onboarding.index')">Cancel</x-alt.button>
        </div>
    </form>
</div>
