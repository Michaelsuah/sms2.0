<div>
    <x-alt.page-header title="Platform configuration" description="The global defaults in force. They change only through a reviewed release, not from this page." />
    <div class="grid gap-4 lg:grid-cols-2" data-platform-config>
        @foreach ($groups as $title => $values)
            <x-alt.card :title="$title">
                <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
                    @foreach ($values as $label => $value)<dt class="font-semibold">{{ $label }}</dt><dd>{{ $value }}</dd>@endforeach
                </dl>
            </x-alt.card>
        @endforeach
    </div>
    <p class="mt-4 text-sm"><a class="alt-link" href="{{ route('platform.features.plans') }}">Plans and their features</a> are managed on the plans screen (permission to manage plans needed).</p>
</div>
