<div>
    <x-alt.page-header title="Notification settings" description="Choose how each notice reaches people, change its wording, and keep SMS texts you use often." />
    @error('form')<x-alt.alert type="danger" class="mb-4">{{ $message }}</x-alt.alert>@enderror
    @if ($notice)<x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>@endif

    <div class="grid gap-4 lg:grid-cols-[1fr_2fr]">
        <x-alt.card title="Notices">
            <ul class="flex flex-col gap-1 text-sm" data-types>
                @foreach ($types as $key => $name)
                    <li><button type="button" wire:click="$set('type', '{{ $key }}')" class="w-full rounded-control px-2 py-1 text-left {{ $type === $key ? 'bg-brand-50 font-semibold' : 'hover:bg-neutral-bg' }}" @if ($type === $key) aria-current="true" @endif>{{ $name }}</button></li>
                @endforeach
            </ul>
        </x-alt.card>

        @if ($type !== '')
            <div class="flex flex-col gap-4">
                <x-alt.card title="How it is sent" description="A notice in the system is always kept as well.">
                    <form wire:submit="saveChannels" class="flex flex-col gap-2" data-channels>
                        @foreach ($allowed as $c)
                            <x-alt.field.checkbox name="channels" id="channel-{{ $c->value }}" :value="$c->value" :label="$channelNames[$c->value]" wire:model="channels" />
                        @endforeach
                        <div><x-alt.button type="submit" :disabled="! $writable">Save</x-alt.button></div>
                    </form>
                </x-alt.card>

                <x-alt.card title="Wording">
                    <div class="mb-3 flex flex-wrap gap-1" role="group" aria-label="Channel">
                        @foreach ($allowed as $c)
                            <x-alt.button :variant="$channel === $c->value ? 'primary' : 'secondary'" size="sm" wire:click="$set('channel', '{{ $c->value }}')">{{ $channelNames[$c->value] }}</x-alt.button>
                        @endforeach
                    </div>
                    <form wire:submit="saveTemplate" class="flex flex-col gap-3" data-template>
                        @if ($channel !== 'sms')<x-alt.field.input name="subject" label="Title" wire:model="subject" />@endif
                        <x-alt.field.textarea name="body" label="Message" wire:model="body" rows="5" help="You can use: {{ '{'.implode('}, {', $placeholders).'}' }}" />
                        <div class="flex gap-2">
                            <x-alt.button type="submit" :disabled="! $writable">Save wording</x-alt.button>
                            <x-alt.button variant="secondary" wire:click="resetTemplate" :disabled="! $writable">Use the AfroLandTech wording</x-alt.button>
                        </div>
                    </form>
                </x-alt.card>
            </div>
        @endif
    </div>

    <x-alt.card title="Saved SMS texts" class="mt-4" description="Texts people can start from on the Send SMS page.">
        <form wire:submit="saveSmsTemplate" class="mb-3 grid gap-3 sm:grid-cols-[1fr_2fr_auto] sm:items-end" data-sms-template>
            <x-alt.field.input name="smsName" label="Name" wire:model="smsName" />
            <x-alt.field.textarea name="smsBody" label="Text" wire:model="smsBody" rows="2" />
            <x-alt.button type="submit" :disabled="! $writable">{{ $smsTemplateId ? 'Save changes' : 'Add' }}</x-alt.button>
        </form>
        <ul class="flex flex-col gap-1 text-sm">
            @forelse ($smsTemplates as $t)
                <li class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-1">
                    <span><span class="font-semibold">{{ $t->name }}</span> — {{ \Illuminate\Support\Str::limit($t->body, 90) }}</span>
                    <span class="flex gap-1">
                        <x-alt.button variant="secondary" size="sm" wire:click="$set('smsTemplateId', '{{ $t->id }}')">Edit</x-alt.button>
                        <x-alt.button variant="danger" size="sm" wire:click="retireSmsTemplate('{{ $t->id }}')" :disabled="! $writable">Remove</x-alt.button>
                    </span>
                </li>
            @empty
                <li class="text-ink-muted">No saved texts yet.</li>
            @endforelse
        </ul>
    </x-alt.card>
</div>
