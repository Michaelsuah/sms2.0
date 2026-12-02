<div @if ($polling) wire:poll.3s @endif>
    <x-alt.page-header :title="$record->school_name" :description="'Onboarding record '.$record->reference.($record->source === 'application' ? ' · from a public application' : '')"
        :breadcrumbs="[['School onboarding', route('platform.onboarding.index')], [$record->reference, null]]" />
    @include('platform-admin::partials.messages')

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <x-alt.badge :status="$record->status->tone()" data-onboarding-status="{{ $record->status->value }}">{{ $record->status->label() }}</x-alt.badge>
        @if ($school)<span class="font-mono text-sm" data-school-code>School code {{ $school->code }}</span>@endif
    </div>

    @foreach ($similar as $match)
        <x-alt.alert type="warning" title="Possible duplicate" class="mb-3" data-duplicate-warning>
            A similar name already exists in this district: {{ $match }}. Check it is not the same school before continuing. This does not stop the record.
        </x-alt.alert>
    @endforeach

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Profile">
            <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                <dt class="font-semibold">County</dt><dd>{{ $record->county?->label() ?? 'Not chosen yet' }}</dd>
                <dt class="font-semibold">District</dt><dd>{{ $record->district?->label() ?? 'Not chosen yet' }}</dd>
                <dt class="font-semibold">Category</dt><dd>{{ $record->category?->name ?? 'Not chosen yet' }}</dd>
                <dt class="font-semibold">Levels</dt><dd>{{ $levels === [] ? 'Not chosen yet' : implode(', ', $levels) }}</dd>
                <dt class="font-semibold">Address</dt><dd>{{ $record->address ?? 'Not given yet' }}</dd>
                <dt class="font-semibold">Coordinates</dt><dd>{{ $record->latitude !== null ? $record->latitude.', '.$record->longitude.' (Pending verification)' : 'Not given' }}</dd>
                <dt class="font-semibold">Estimated enrolment</dt><dd>{{ $record->estimated_enrolment !== null ? number_format($record->estimated_enrolment).' (planning estimate)' : 'Not given yet' }}</dd>
                <dt class="font-semibold">Operating currency</dt><dd>{{ $record->operating_currency ?? 'Not chosen yet' }}</dd>
                <dt class="font-semibold">Plan</dt><dd>{{ $record->plan_key ?? 'No plan' }}</dd>
            </dl>
        </x-alt.card>
        <x-alt.card title="Contacts">
            @if ($contacts)
                <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]" data-contacts>
                    <dt class="font-semibold">Principal</dt><dd>{{ $record->principal_name ?? '—' }}</dd>
                    <dt class="font-semibold">Principal's phone</dt><dd>{{ $record->principal_phone ?? '—' }}</dd>
                    <dt class="font-semibold">Principal's email</dt><dd>{{ $record->principal_email ?? '—' }}</dd>
                    <dt class="font-semibold">First administrator</dt><dd>{{ $record->admin_name ?? '—' }}</dd>
                    <dt class="font-semibold">Administrator's email</dt><dd>{{ $record->admin_email ?? '—' }}</dd>
                    <dt class="font-semibold">Photos</dt>
                    <dd class="flex gap-3">
                        @if ($record->principal_photo_file_id)<a class="alt-link" href="{{ route('platform.onboarding.photo', ['reference' => $record->reference, 'kind' => 'principal']) }}">Principal photo</a>@endif
                        @if ($record->school_photo_file_id)<a class="alt-link" href="{{ route('platform.onboarding.photo', ['reference' => $record->reference, 'kind' => 'school']) }}">School photo</a>@endif
                        @if (! $record->principal_photo_file_id && ! $record->school_photo_file_id) None @endif
                    </dd>
                </dl>
            @else
                <p class="text-sm text-ink-muted" data-contacts-hidden>Contact details are restricted. You do not have contact access.</p>
                @if ($approverEmail)
                    <p class="mt-2 text-sm" data-approver-admin-email>The first School Administrator will sign in with <span class="font-mono">{{ $approverEmail }}</span>. Check it belongs to the school before approving.</p>
                @endif
            @endif
        </x-alt.card>
    </div>

    <x-alt.alert type="info" class="mt-4" data-notices-later>Status messages to the applicant are not sent yet: they start with the notification service (Prompt 18). Tell the applicant yourself for now. The administrator's invitation email is sent.</x-alt.alert>

    <x-alt.card title="What happens next" class="mt-4">
        @if ($mayEdit)
            <div class="mb-3"><x-alt.button variant="secondary" icon="pencil" :href="route('platform.onboarding.edit', ['reference' => $record->reference])">Change the draft</x-alt.button></div>
        @endif
        @if ($maySubmit)
            <x-alt.confirm action="submit" title="Send for approval?" text="The record can no longer be changed. Another administrator must approve it before the school is set up." confirm-text="Yes, send it">Send for approval</x-alt.confirm>
        @elseif ($record->status->value === 'submitted')
            @if ($mayDecide && ! $preparedByMe)
                <div class="flex flex-col gap-4">
                    <x-alt.field.textarea name="note" label="Note with the approval (optional)" wire:model="note" rows="2" />
                    <div><x-alt.confirm action="approve" title="Approve this school?" text="The school can then be set up with its own database." confirm-text="Yes, approve">Approve</x-alt.confirm></div>
                    <x-alt.field.textarea name="rejectReason" label="Reason for rejecting" wire:model="rejectReason" rows="2" help="Required to reject. Notices to the applicant start with the notification service (Prompt 18); until then tell them yourself." />
                    <div><x-alt.confirm action="reject" title="Reject this record?" text="The record is closed and cannot be set up." confirm-text="Yes, reject" danger>Reject</x-alt.confirm></div>
                </div>
            @elseif ($preparedByMe)
                <p class="text-sm" data-other-approver>You prepared or submitted this record, so another administrator must approve or reject it.</p>
            @else
                <p class="text-sm">Waiting for an administrator with approval permission.</p>
            @endif
        @elseif ($record->status->value === 'rejected')
            <p class="text-sm">Rejected{{ $record->decision_reason ? ': '.$record->decision_reason : '' }}.</p>
        @endif

        @if ($mayProvision)
            <x-alt.confirm action="provision" :title="$run ? 'Resume set-up?' : 'Set up this school?'"
                text="The school gets its permanent code, its own database, default roles and settings, a setup checklist, and the first administrator is invited by email."
                :confirm-text="$run ? 'Yes, resume' : 'Yes, set it up'" icon="school">{{ $run ? 'Resume set-up' : 'Set up the school' }}</x-alt.confirm>
        @elseif ($record->status->value === 'approved')
            <p class="text-sm">Approved. An administrator with provisioning permission can now set up the school.</p>
        @endif
    </x-alt.card>

    @if ($run)
        <x-alt.card :title="'Set-up: '.$run->label()" class="mt-4">
            @if ($run->last_error)
                <x-alt.alert type="danger" class="mb-3" data-run-error>Set-up stopped: {{ $run->last_error }} Fix the cause, then choose “Resume set-up”. Finished steps are not repeated.</x-alt.alert>
            @endif
            <ol class="flex flex-col gap-2" data-provisioning-steps>
                @foreach ($run->steps as $step)
                    @php($tone = match ($step->status) { 'done' => 'success', 'pending_hook' => 'info', 'failed' => 'danger', 'running' => 'warning', default => 'neutral' })
                    @php($text = match ($step->status) { 'done' => 'Done', 'pending_hook' => 'Opens later', 'failed' => 'Stopped', 'running' => 'Working', default => 'Waiting' })
                    <li class="flex flex-col gap-1 rounded-control border border-line p-3 sm:flex-row sm:items-center sm:justify-between" data-step="{{ $step->step }}" data-step-status="{{ $step->status }}">
                        <span><span class="font-semibold">{{ $loop->iteration }}. {{ $labels[$step->step] ?? $step->step }}</span>
                            @if ($step->status === 'pending_hook' && isset($step->detail['instruction']))<span class="block text-sm text-ink-muted">{{ $step->detail['instruction'] }}</span>@endif
                            @if ($step->error)<span class="block text-sm text-danger-fg">{{ $step->error }}</span>@endif
                        </span>
                        <x-alt.badge :status="$tone">{{ $text }}</x-alt.badge>
                    </li>
                @endforeach
            </ol>
        </x-alt.card>
    @endif
</div>
