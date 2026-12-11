@php
    $label = fn ($s) => ucfirst(str_replace('_', ' ', $s));
    $date = fn ($d) => $d ? $d->setTimezone('Africa/Monrovia')->format('j M Y H:i') : '—';
@endphp
<div>
    <x-alt.page-header :title="'Lifecycle · '.($school?->name ?? $tenant->school_code)" :description="'School code '.$tenant->school_code"
        :breadcrumbs="[['Platform console', route('platform.console.schools')], [$tenant->school_code, route('platform.console.school', ['code' => $tenant->school_code])], ['Lifecycle', null]]" />
    @include('platform-admin::partials.messages')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-lifecycle-summary>
        <x-alt.stat-card label="Status" :value="$label($tenant->status->value)" icon="shield-check" :hint="$tenant->suspension_cause ? 'Cause: '.$label($tenant->suspension_cause) : null" />
        <x-alt.stat-card label="Website" :value="$tenant->website_status === 'online' ? 'Online' : 'Holding page'" icon="monitor-smartphone" />
        <x-alt.stat-card label="Directory listing" :value="$tenant->directory_status === 'listed' ? 'Listed' : 'Inactive'" icon="list-checks" />
        <x-alt.stat-card label="Archive" :value="$label($tenant->archive_status)" icon="layers" />
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Timeline (D-20)">
            <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]" data-timeline>
                <dt class="font-semibold">Cancellation requested</dt><dd>{{ $date($tenant->cancellation_requested_at) }}@if ($tenant->cancellation_category) · {{ $categories[$tenant->cancellation_category] ?? $tenant->cancellation_category }}@endif</dd>
                <dt class="font-semibold">Takes effect</dt><dd>{{ $tenant->cancellation_effective_at ? $date($tenant->cancellation_effective_at) : ($tenant->cancellation_requested_at && ! $tenant->cancelled_at ? 'When a platform user confirms it' : '—') }}</dd>
                <dt class="font-semibold">Cancelled (day 0)</dt><dd data-cancelled-at>{{ $date($tenant->cancelled_at) }}</dd>
                <dt class="font-semibold">Grace ends</dt><dd>{{ $date($tenant->grace_ends_at) }}@if ($tenant->grace_days !== null) (day {{ $tenant->grace_days }})@endif</dd>
                <dt class="font-semibold">Final warning</dt><dd data-warning-at>{{ $date($tenant->final_warning_at) }}@if ($tenant->final_warning_at) (day {{ $tenant->grace_days + $tenant->retention_days - $tenant->final_warning_days }}{{ $tenant->final_warning_sent_at ? ', sent' : '' }})@endif</dd>
                <dt class="font-semibold">Scheduled deletion</dt><dd data-deletion-at>{{ $date($tenant->scheduled_deletion_at) }}@if ($tenant->scheduled_deletion_at) (day {{ $tenant->grace_days + $tenant->retention_days }}, earliest; needs two approvals)@endif</dd>
                <dt class="font-semibold">Timings that would apply</dt><dd>Grace {{ $timings->graceDays }} days + retention {{ $timings->retentionDays }} days = {{ $timings->totalDays() }} days; warning {{ $timings->finalWarningDays }} days before{{ $timings->agreementId ? ' (written agreement)' : ' (platform default)' }}</dd>
            </dl>
            @if ($deletion)
                <p class="mt-3 text-sm"><a class="alt-link" href="{{ route('platform.console.deletion', ['request' => $deletion->id]) }}" data-deletion-link>Deletion request: {{ $label($deletion->status) }}</a></p>
            @endif
        </x-alt.card>

        <x-alt.card title="Lifecycle actions">
            @if (! $mayLifecycle)
                <p class="text-sm text-ink-muted">You can see this school's lifecycle. Changing it needs the "Suspend, cancel and reactivate schools" permission.</p>
            @else
                <div class="flex flex-col gap-3" data-lifecycle-actions>
                    <x-alt.field.textarea name="reason" label="Reason (recorded in the history and audit log)" wire:model="reason" rows="2" />
                    @if ($tenant->status === $statuses::Active || ($tenant->status === $statuses::Suspended && $tenant->suspension_cause === 'non_payment' && ! $tenant->cancellation_requested_at))
                        <x-alt.field.select name="category" label="Cancellation category" :options="$categories" wire:model="category" />
                        <x-alt.field.date name="effectiveOn" label="Date it takes effect (optional)" wire:model="effectiveOn" help="Leave empty to confirm it yourself later. The school can withdraw until then." />
                        <x-alt.confirm action="requestCancellation" title="Record a cancellation?" text="Nothing changes for the school until the cancellation takes effect. Its administrators and Principal are told and offered their data export." confirm-text="Yes, record it">Record cancellation</x-alt.confirm>
                    @endif
                    @if ($tenant->cancellation_requested_at && ! $tenant->cancelled_at)
                        <div class="flex flex-wrap gap-2">
                            <x-alt.confirm action="confirmCancellation" title="Cancel this school now?" text="Access is suspended at once, the website shows a holding page and the directory listing turns inactive. The deletion date is set {{ $timings->totalDays() }} days from now. No data is deleted." confirm-text="Yes, cancel now" danger>Confirm cancellation now</x-alt.confirm>
                            <x-alt.confirm action="withdrawCancellation" title="Withdraw the cancellation?" text="The school keeps normal access." confirm-text="Yes, withdraw" variant="secondary">Withdraw cancellation</x-alt.confirm>
                        </div>
                    @endif
                    @if ($tenant->status === $statuses::Active)
                        <x-alt.confirm action="suspendForNonPayment" title="Suspend for non-payment?" text="The school's users cannot use the system, but can still view and pay their AfroLandTech charges. No deletion clock starts." confirm-text="Yes, suspend" variant="secondary">Suspend for non-payment</x-alt.confirm>
                    @endif
                    @if (in_array($tenant->status, [$statuses::Suspended, $statuses::Archived], true) && ! $warningStarted)
                        <x-alt.confirm action="reactivate" title="Reactivate this school?" text="Access, website and directory listing are restored and any deletion date is cleared." confirm-text="Yes, reactivate">Reactivate</x-alt.confirm>
                    @endif
                    @if ($warningStarted && in_array($tenant->status, [$statuses::Suspended, $statuses::Archived], true))
                        <x-alt.alert type="warning" title="Final warning stage (D-23)">Reactivation now needs a record of how the cause of the cancellation was settled and the approval of a different Platform Super Administrator, before {{ $date($tenant->scheduled_deletion_at) }}.</x-alt.alert>
                        <x-alt.field.input name="settlement" label="Settlement reference" wire:model="settlement" />
                        <x-alt.confirm action="requestLateReactivation" title="Request reactivation?" text="A different Platform Super Administrator must approve it before the scheduled deletion time." confirm-text="Yes, request">Request reactivation</x-alt.confirm>
                    @endif
                </div>
            @endif
        </x-alt.card>
    </div>

    <x-alt.card title="Reactivation requested by the school" class="mt-4">
        @forelse ($schoolRequests as $r)
            <div class="mb-3 rounded-control border border-line p-3 text-sm" wire:key="sre-{{ $r->id }}" data-school-reactivation="{{ $r->status }}">
                <p><x-alt.badge :status="match ($r->status) { 'completed' => 'success', 'pending' => 'warning', default => 'neutral' }">{{ $label($r->status) }}</x-alt.badge> {{ $date($r->requested_at) }}@if ($r->decision_reason) · {{ $r->decision_reason }}@endif</p>
                <p>{{ $r->reason }}</p>
                @if ($r->status === 'pending' && $mayLifecycle)
                    <p class="mt-1 text-ink-muted">To accept it, use "Reactivate" above (or, after the final warning, a late reactivation request). Accepting completes this request.</p>
                    <x-alt.field.input :name="'decision.'.$r->id" label="Reason for declining" wire:model="decision.{{ $r->id }}" />
                    @error('decision-'.$r->id)<x-alt.alert type="danger">{{ $message }}</x-alt.alert>@enderror
                    <x-alt.confirm class="mt-2" action="declineSchoolReactivation" :args="[$r->id]" title="Decline the school's request?" text="The school sees your reason. The lifecycle continues." confirm-text="Yes, decline" variant="secondary">Decline</x-alt.confirm>
                @endif
            </div>
        @empty
            <p class="text-sm text-ink-muted">None.</p>
        @endforelse
    </x-alt.card>

    <x-alt.card title="Reactivation requests after the final warning" class="mt-4">
        @forelse ($reactivations as $r)
            <div class="mb-3 rounded-control border border-line p-3 text-sm" wire:key="re-{{ $r->id }}" data-reactivation="{{ $r->status }}">
                <p><x-alt.badge :status="match ($r->status) { 'approved' => 'success', 'pending' => 'warning', default => 'neutral' }">{{ $label($r->status) }}</x-alt.badge> {{ $date($r->requested_at) }} by {{ $r->requester?->name }} · settlement: {{ $r->settlement_reference }}</p>
                <p>{{ $r->reason }}</p>
                @if ($r->status === 'pending' && $isSuper)
                    <x-alt.field.input :name="'decision.'.$r->id" label="Decision reason" wire:model="decision.{{ $r->id }}" />
                    @error('decision-'.$r->id)<x-alt.alert type="danger">{{ $message }}</x-alt.alert>@enderror
                    <div class="mt-2 flex gap-2">
                        <x-alt.confirm action="decideReactivation" :args="[$r->id, true]" title="Approve the reactivation?" text="The school becomes active again and its deletion date is cleared." confirm-text="Yes, approve">Approve</x-alt.confirm>
                        <x-alt.confirm action="decideReactivation" :args="[$r->id, false]" title="Reject the reactivation?" text="The deletion timeline continues." confirm-text="Yes, reject" variant="secondary">Reject</x-alt.confirm>
                    </div>
                @endif
            </div>
        @empty
            <p class="text-sm text-ink-muted">None.</p>
        @endforelse
    </x-alt.card>

    <x-alt.card title="Retention agreement (D-25)" class="mt-4">
        <p class="mb-3 text-sm">Platform default: grace {{ $defaults->graceDays }} days, retention {{ $defaults->retentionDays }} days, final warning {{ $defaults->finalWarningDays }} days inside retention. Other periods need a signed written agreement approved by a Platform Super Administrator.</p>
        @foreach ($agreements as $a)
            <div class="mb-2 rounded-control border border-line p-3 text-sm" wire:key="ag-{{ $a->id }}" data-agreement="{{ $a->status }}">
                <p><x-alt.badge :status="match ($a->status) { 'approved' => 'success', 'pending' => 'warning', default => 'neutral' }">{{ $label($a->status) }}</x-alt.badge> {{ $a->agreement_reference }} · signed {{ $a->signed_on->format('j M Y') }} · grace {{ $a->grace_days }} + retention {{ $a->retention_days }} days</p>
                @if ($a->status === 'pending' && $isSuper)
                    <x-alt.field.input :name="'decision.'.$a->id" label="Decision reason" wire:model="decision.{{ $a->id }}" />
                    @error('decision-'.$a->id)<x-alt.alert type="danger">{{ $message }}</x-alt.alert>@enderror
                    <div class="mt-2 flex gap-2">
                        <x-alt.confirm action="decideAgreement" :args="[$a->id, true]" title="Approve this agreement?" text="Its periods apply if this school is cancelled." confirm-text="Yes, approve">Approve</x-alt.confirm>
                        <x-alt.confirm action="decideAgreement" :args="[$a->id, false]" title="Reject this agreement?" text="The platform default keeps applying." confirm-text="Yes, reject" variant="secondary">Reject</x-alt.confirm>
                    </div>
                @endif
            </div>
        @endforeach
        @if ($mayLifecycle && ! $tenant->cancelled_at)
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-alt.field.input name="agreementReference" label="Agreement reference" wire:model="agreementReference" />
                <x-alt.field.date name="agreementSignedOn" label="Signed on" wire:model="agreementSignedOn" />
                <x-alt.field.input name="agreementGrace" label="Grace days" type="number" wire:model="agreementGrace" />
                <x-alt.field.input name="agreementRetention" label="Retention days" type="number" wire:model="agreementRetention" />
            </div>
            <x-alt.confirm class="mt-3" action="recordAgreement" title="Record this agreement?" text="It applies only after a different Platform Super Administrator approves it." confirm-text="Yes, record">Record agreement</x-alt.confirm>
        @endif
    </x-alt.card>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Notices to the school (D-24)">
            <ul class="flex flex-col gap-2 text-sm" data-notices>
                @forelse ($notices as $n)
                    <li>{{ $date($n->recorded_at) }} · {{ $n->title() }} · {{ $n->external_delivery === 'suppressed' ? 'not sent ('.$label((string) $n->suppressed_reason).')' : 'sent to the school\'s administrators through the Notification Engine' }}</li>
                @empty
                    <li class="text-ink-muted">No notices yet.</li>
                @endforelse
            </ul>
        </x-alt.card>
        <x-alt.card title="Status history">
            <ul class="flex flex-col gap-2 text-sm" data-history>
                @foreach ($history as $h)
                    <li>{{ $date($h->changed_at) }} · {{ $h->from_status ? $label($h->from_status->value) : '—' }} → {{ $label($h->to_status->value) }} · {{ $h->reason }}</li>
                @endforeach
            </ul>
        </x-alt.card>
    </div>
</div>
