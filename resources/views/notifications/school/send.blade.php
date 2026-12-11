<div>
    <x-alt.page-header title="Send SMS" description="Write a message, check who gets it and what it costs, then send it now or at a set time." />

    @error('form')<x-alt.alert type="danger" class="mb-4">{{ $message }}</x-alt.alert>@enderror
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @unless ($writable)<x-alt.alert type="warning" class="mb-4">SMS is read-only for your school: you can see your messages but not send new ones.</x-alt.alert>@endunless

    <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
        <x-alt.card title="Your message">
            <form wire:submit="send" class="flex flex-col gap-3" data-compose>
                <x-alt.field.select name="audience" label="Send to" wire:model.live="audience" :options="$audiences" required />
                @if ($audience === 'individual')
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-alt.field.input name="phone" label="Phone number" type="tel" wire:model.live.debounce.500ms="phone" help="Liberian number, for example 0886 123 456" required autocomplete="off" />
                        <x-alt.field.input name="label" label="Name (optional)" wire:model.blur="label" help="Shown in your history instead of the number" />
                    </div>
                @elseif ($audience === 'class')
                    <x-alt.field.select name="target" label="Class" wire:model.live="target" :options="$sections" placeholder="Choose a class" required help="You can message the parents of the classes you are assigned to." />
                @elseif ($audience === 'level')
                    <x-alt.field.select name="target" label="Grade or level" wire:model.live="target" :options="$levels" placeholder="Choose a level" required />
                @endif

                @if ($templates !== [])
                    <div class="flex items-end gap-2">
                        <div class="grow"><x-alt.field.select name="template" label="Start from a saved message" wire:model.live="template" :options="$templates" placeholder="Choose a saved message" /></div>
                    </div>
                @endif

                <x-alt.field.textarea name="message" label="Message" wire:model.live.debounce.400ms="message" rows="5" required
                    help="Personal touch: {recipient_name} and {school_name} are filled in for each person." />

                @if ($canEmergency)
                    <x-alt.field.checkbox name="emergency" label="This is an Emergency SMS" wire:model.live="emergency"
                        help="Sent first. If your balance is not enough, it can use your school's emergency allowance for this term, which is taken back from your next credits." />
                @endif
                @unless ($emergency)
                    <x-alt.field.checkbox name="schedule" label="Send later" wire:model.live="schedule" help="The credits are set aside now and released if you cancel." />
                    @if ($schedule)
                        <x-alt.field.input name="scheduledFor" label="Date and time (Monrovia time)" type="datetime-local" wire:model.blur="scheduledFor" required />
                    @endif
                @endunless

                <div class="flex flex-wrap gap-2">
                    <x-alt.button type="submit" icon="send" :disabled="! $writable || ($preview && $preview->shortfall($emergency) > 0)" wire:loading.attr="disabled" data-send>
                        {{ $schedule && ! $emergency ? 'Schedule message' : 'Send message' }}
                    </x-alt.button>
                </div>
            </form>
        </x-alt.card>

        <x-alt.card title="Before you send" description="Recipients, message length and cost.">
            @if ($previewError)
                <x-alt.alert type="warning">{{ $previewError }}</x-alt.alert>
            @elseif ($preview)
                <dl class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm" data-preview>
                    <dt>Recipients with a phone</dt><dd class="text-right font-semibold" data-recipients>{{ $preview->recipients - $preview->withoutPhone }}</dd>
                    @if ($preview->withoutPhone > 0)<dt>Without a phone (skipped)</dt><dd class="text-right">{{ $preview->withoutPhone }}</dd>@endif
                    <dt>Characters</dt><dd class="text-right">{{ $preview->characters }} ({{ $preview->encoding === 'ucs2' ? 'special characters' : 'standard' }})</dd>
                    <dt>Parts per message</dt><dd class="text-right" data-segments>{{ $preview->segments }}</dd>
                    <dt>Left in this part</dt><dd class="text-right">{{ $preview->remainingInSegment }}</dd>
                    <dt class="font-semibold">Cost</dt><dd class="text-right font-semibold" data-cost>{{ $preview->cost }} credits</dd>
                    <dt>Available</dt><dd class="text-right" data-available>{{ max(0, $preview->available) }}</dd>
                    @if ($emergency && $preview->emergencyRemaining !== null)
                        <dt>Emergency allowance left{{ $preview->termLabel ? ' ('.$preview->termLabel.')' : '' }}</dt><dd class="text-right">{{ $preview->emergencyRemaining }}</dd>
                    @endif
                </dl>
                @if ($text = \App\Modules\Notifications\Livewire\School\SendSmsPage::shortfallText($preview, $emergency))
                    <x-alt.alert type="danger" class="mt-3" data-shortfall>{{ $text }}</x-alt.alert>
                @endif
                @if ($preview->encoding === 'ucs2')
                    <p class="mt-2 text-xs text-ink-muted">Special characters (for example emoji or curly quotes) make each part shorter: 70 characters instead of 160.</p>
                @endif
            @else
                <p class="text-sm text-ink-muted">Choose who to send to and write your message to see the cost.</p>
            @endif
        </x-alt.card>
    </div>

    <x-alt.card title="Your recent messages" class="mt-4">
        @if ($mine->isEmpty())
            <x-alt.empty-state title="No messages yet" description="Messages you send appear here with their delivery status." icon="send" />
        @else
            <ul class="flex flex-col gap-2 text-sm" data-mine>
                @foreach ($mine as $m)
                    @php($c = $counts[$m->id] ?? [])
                    <li class="rounded-control border border-line p-3" data-message="{{ $m->id }}" data-status="{{ $m->status }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>
                                <span class="font-mono">{{ $m->created_at->setTimezone('Africa/Monrovia')->format('Y-m-d H:i') }}</span> ·
                                {{ \App\Modules\Notifications\Livewire\School\SendSmsPage::AUDIENCE_LABELS[$m->audience] ?? ucfirst($m->audience) }} ·
                                {{ $m->recipient_count }} recipient(s) · {{ $m->cost_credits }} credits
                                @if ($m->emergency)<x-alt.badge status="danger">Emergency</x-alt.badge>@endif
                            </span>
                            <span class="flex flex-wrap gap-1">
                                @if ($m->status === 'scheduled')<x-alt.badge status="info">Scheduled {{ $m->scheduled_for?->setTimezone('Africa/Monrovia')->format('Y-m-d H:i') }}</x-alt.badge>@endif
                                @if ($m->status === 'cancelled')<x-alt.badge>Cancelled</x-alt.badge>@endif
                                @foreach (['delivered' => 'success', 'sent' => 'info', 'queued' => 'neutral', 'sending' => 'neutral', 'failed' => 'danger'] as $s => $tone)
                                    @if (($c[$s] ?? 0) > 0)<x-alt.badge :status="$tone">{{ $c[$s] }} {{ $s }}</x-alt.badge>@endif
                                @endforeach
                            </span>
                        </div>
                        <p class="mt-1 line-clamp-2 text-ink-muted">{{ $m->body }}</p>
                        <div class="mt-2 flex flex-wrap items-end gap-2">
                            <x-alt.button variant="secondary" size="sm" wire:click="$set('opened', '{{ $opened === $m->id ? '' : $m->id }}')">{{ $opened === $m->id ? 'Hide recipients' : 'Recipients' }}</x-alt.button>
                            @if ($m->status === 'scheduled' && $writable)
                                <div class="w-56"><x-alt.field.input name="cancelReason" label="Reason for cancelling" wire:model="cancelReason" /></div>
                                <x-alt.button variant="danger" size="sm" wire:click="cancel('{{ $m->id }}')" data-cancel>Cancel and release credits</x-alt.button>
                            @endif
                        </div>
                        @if ($opened === $m->id)
                            <table class="mt-2 w-full text-left text-xs" data-recipients-table>
                                <thead><tr><th class="py-1">Recipient</th><th>Number</th><th>Status</th><th>Detail</th></tr></thead>
                                <tbody>
                                    @foreach ($openedRecipients as $r)
                                        <tr class="border-t border-line" data-recipient-status="{{ $r->status }}">
                                            <td class="py-1">{{ $r->recipient_label ?? '—' }}</td><td class="font-mono">{{ $r->address_hint ?? '—' }}</td>
                                            <td>{{ ucfirst($r->status) }}</td>
                                            <td>@if ($r->status === 'failed'){{ $r->failure_class === 'post_acceptance' ? 'Not delivered by the network (charged)' : 'Not sent (not charged)' }}: {{ str_replace('_', ' ', (string) $r->failure_reason) }}@endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-alt.card>
</div>
