<div>
    <x-alt.page-header title="School settings" description="How your school appears and the words it uses. Your official name, code and location are kept by AfroLandTech; ask for changes on the School profile page." />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror
    @unless ($writable)<x-alt.alert type="warning" class="mb-4">School Configuration is read-only for your school.</x-alt.alert>@endunless

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Name and colours">
            <form wire:submit="saveBranding" class="flex flex-col gap-4" novalidate>
                <x-alt.field.input name="display_name" label="Name shown on your screens and documents (optional)" wire:model="display_name" help="Leave empty to use your official name." />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-alt.field.input name="primary_colour" type="color" label="Main colour" wire:model="primary_colour" help="White text must be easy to read on it." />
                    <x-alt.field.input name="accent_colour" type="color" label="Second colour" wire:model="accent_colour" />
                </div>
                <div class="flex items-center gap-3 text-sm" aria-hidden="true">
                    <span class="rounded-control px-3 py-2 font-semibold text-white" style="background: {{ preg_match('/^#[0-9a-fA-F]{6}$/', $primary_colour) ? $primary_colour : '#14606c' }}">Example button</span>
                    <span class="rounded-control border-2 px-3 py-2" style="border-color: {{ preg_match('/^#[0-9a-fA-F]{6}$/', $accent_colour) ? $accent_colour : '#b45309' }}">Example highlight</span>
                </div>
                @if ($writable)<div><x-alt.button type="submit" icon="check">Save name and colours</x-alt.button></div>@endif
            </form>
        </x-alt.card>

        <x-alt.card title="Logo">
            @if ($logoUrl)<img src="{{ $logoUrl }}" alt="Current school logo" class="mb-3 max-h-24 w-auto" data-logo>@else<p class="mb-3 text-sm text-ink-muted">No logo yet.</p>@endif
            @if ($writable)
                <form wire:submit="saveLogo" class="flex flex-col gap-3" novalidate>
                    <x-alt.field.file name="logo" label="Choose a picture" wire:model="logo" accept="image/png,image/jpeg,image/webp" help="PNG, JPEG or WebP, at most 512 KB." />
                    <div><x-alt.button type="submit" icon="upload">Save logo</x-alt.button></div>
                </form>
            @endif
        </x-alt.card>

        <x-alt.card title="Words your school uses">
            <form wire:submit="saveTerminology" class="flex flex-col gap-4" novalidate>
                @foreach ($terms as $key => $value)
                    <x-alt.field.input :name="'terms.'.$key" :label="$termHelp[$key]" wire:model="terms.{{ $key }}" required />
                @endforeach
                <p class="text-sm text-ink-muted">Words for semesters, periods and terms are set in each academic structure.</p>
                @if ($writable)<div><x-alt.button type="submit" icon="check">Save words</x-alt.button></div>@endif
            </form>
        </x-alt.card>

        <x-alt.card title="Time and money">
            <form wire:submit="saveTimezone" class="mb-4 flex flex-col gap-3" novalidate>
                <x-alt.field.select name="timezone" label="Timezone for showing times" wire:model="timezone" :options="$timezones" help="Liberia uses Africa/Monrovia. Times are always stored the same way; this only changes how they are shown." />
                @if ($writable)<div><x-alt.button type="submit" variant="secondary" icon="check">Save timezone</x-alt.button></div>@endif
            </form>
            <form wire:submit="saveCurrency" class="flex flex-col gap-3" novalidate>
                <x-alt.field.select name="currency" label="Operating currency" wire:model="currency" :options="['LRD' => 'Liberian dollar (LRD)', 'USD' => 'US dollar (USD)']" help="The default for new fees. Each fee can still be in LRD or USD." />
                @if ($writable)<div><x-alt.button type="submit" variant="secondary" icon="check">Save currency</x-alt.button></div>@endif
            </form>
        </x-alt.card>
    </div>
</div>
