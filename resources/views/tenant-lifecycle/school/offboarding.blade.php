@php
    $date = fn ($d) => $d ? $d->setTimezone('Africa/Monrovia')->format('j F Y') : '—';
    $status = $tenant->status->value;
@endphp
<div>
    <x-alt.page-header title="Your school on AfroLandTech" description="Your school's service status, messages from AfroLandTech and your data export." />
    @if ($notice)<x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>@endif

    <div data-lifecycle-banner="{{ $status }}">
        @if ($status === 'active')
            <x-alt.alert type="info" class="mb-4">Your school is active. You can export your school's data at any time.</x-alt.alert>
        @elseif ($status === 'cancellation_requested')
            <x-alt.alert type="warning" class="mb-4" title="Cancellation requested">Your school keeps normal access until the cancellation takes effect{{ $tenant->cancellation_effective_at ? ' on '.$date($tenant->cancellation_effective_at) : '' }}. It can be withdrawn until then. Please export your data now.</x-alt.alert>
        @elseif ($tenant->cancelled_at && $tenant->finalWarningStarted())
            <x-alt.alert type="danger" class="mb-4" title="Final warning">Your school's data is scheduled for permanent deletion on {{ $date($tenant->scheduled_deletion_at) }} (after approval by two AfroLandTech staff). This is the last chance to export your data.</x-alt.alert>
        @elseif ($tenant->cancelled_at)
            <x-alt.alert type="warning" class="mb-4" title="Your school's service is cancelled">Access is suspended. Your data is kept safely: grace period until {{ $date($tenant->grace_ends_at) }}, then a retention period. Deletion is not possible before {{ $date($tenant->scheduled_deletion_at) }}. Contact AfroLandTech to reactivate.</x-alt.alert>
        @else
            <x-alt.alert type="warning" class="mb-4" title="Access suspended">Your school's access is suspended. You can still view and pay your AfroLandTech charges and export your data.</x-alt.alert>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Messages from AfroLandTech">
            <ul class="flex flex-col gap-2 text-sm" data-school-notices>
                @forelse ($notices as $n)
                    <li><span class="font-semibold">{{ $n->title() }}</span> · {{ $date($n->recorded_at) }}@if ($n->export_offered) · <span>Export your data below.</span>@endif
                        @if ($n->stage === 'manual_export')<span class="block text-ink-muted">Reason: {{ $n->details['reason_category'] ?? '' }}</span>@endif
                    </li>
                @empty
                    <li class="text-ink-muted">No messages.</li>
                @endforelse
            </ul>
        </x-alt.card>

        @if ($mayExport)
            <x-alt.card title="Export your school's data">
                <p class="mb-2 text-sm">A ZIP file with your records as spreadsheets (CSV) and a list of what it contains. It is kept for {{ config('alt.tenant_export.structured_expiry_days') }} days.</p>
                @error('export')<x-alt.alert type="danger" class="mb-2">{{ $message }}</x-alt.alert>@enderror
                <x-alt.button icon="download" wire:click="requestExport" data-request-structured-export>Prepare my export</x-alt.button>
                <ul class="mt-3 flex flex-col gap-1 text-sm" data-structured-exports>
                    @foreach ($exports as $e)
                        <li>{{ $date($e->requested_at) }} · {{ ucfirst($e->status) }}
                            @if ($e->status === 'ready' && ! $e->expires_at?->isPast())
                                · <a class="alt-link" href="{{ route('school.offboarding.export', ['export' => $e->id]) }}">Download</a> (until {{ $date($e->expires_at) }})
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-alt.card>
        @endif
    </div>

    @if ($parentNotice)
        <x-alt.card title="Notice for parents (you may copy and edit it)" class="mt-4">
            <p class="mb-2 text-sm">Informing parents and guardians is your school's responsibility. This ready-made notice can help.</p>
            <textarea class="alt-control h-64 w-full font-mono text-sm" readonly aria-label="Notice for parents" data-parent-notice>{{ $parentNotice }}</textarea>
        </x-alt.card>
    @endif

    @if (in_array($status, ['suspended', 'archived'], true) && ($mayCancel || $reactivationRequests->isNotEmpty()))
        <x-alt.card title="Ask AfroLandTech to reactivate your school" class="mt-4" data-school-reactivation>
            @if ($reactivationRequests->isNotEmpty())
                <ul class="mb-3 flex flex-col gap-1 text-sm">
                    @foreach ($reactivationRequests as $r)
                        <li>{{ $r->requested_at->setTimezone('Africa/Monrovia')->format('j M Y H:i') }} · {{ ucfirst($r->status) }}@if ($r->decision_reason) · {{ $r->decision_reason }}@endif</li>
                    @endforeach
                </ul>
            @endif
            @if ($mayCancel && ! $reactivationRequests->contains('status', 'pending'))
                <p class="mb-2 text-sm">AfroLandTech reviews the request. Nothing is deleted while it is open; after the final deletion warning, reactivation also needs a settlement and a second AfroLandTech approval.</p>
                @error('reactivationReason')<x-alt.alert type="danger" class="mb-2">{{ $message }}</x-alt.alert>@enderror
                <x-alt.field.textarea name="reason" label="Why should your school be reactivated?" wire:model="reason" rows="2" />
                <x-alt.button class="mt-2" wire:click="requestReactivation">Send reactivation request</x-alt.button>
            @endif
        </x-alt.card>
    @endif

    @if ($mayCancel && in_array($status, ['active', 'cancellation_requested'], true) && ! $tenant->cancelled_at)
        <x-alt.card title="Cancel the AfroLandTech service" class="mt-4">
            @error('reason')<x-alt.alert type="danger" class="mb-2">{{ $message }}</x-alt.alert>@enderror
            @if ($status === 'active' && ! $tenant->cancellation_requested_at)
                <x-alt.field.select name="category" label="Why?" :options="$categories" wire:model="category" :placeholder="null" />
                <x-alt.field.textarea name="reason" label="Details for AfroLandTech" wire:model="reason" rows="2" />
                <x-alt.confirm class="mt-2" action="requestCancellation" title="Request cancellation?" text="Nothing changes until AfroLandTech confirms the date. You can withdraw the request until then. Your data is never deleted immediately." confirm-text="Yes, request" danger>Request cancellation</x-alt.confirm>
            @else
                <x-alt.field.textarea name="reason" label="Why are you withdrawing?" wire:model="reason" rows="2" />
                <x-alt.confirm class="mt-2" action="withdrawCancellation" title="Withdraw the cancellation request?" text="Your school keeps its normal service." confirm-text="Yes, withdraw">Withdraw cancellation request</x-alt.confirm>
            @endif
        </x-alt.card>
    @endif
</div>
