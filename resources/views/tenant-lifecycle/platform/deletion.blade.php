@php
    $label = fn ($s) => ucfirst(str_replace('_', ' ', (string) $s));
    $date = fn ($d) => $d ? $d->setTimezone('Africa/Monrovia')->format('j M Y H:i') : '—';
    $backup = $request->preDeletionExport;
@endphp
<div>
    <x-alt.page-header :title="'Permanent deletion · school '.$tenant->school_code" :description="'Status: '.$label($request->status).' · scheduled '.$date($request->scheduled_deletion_at)"
        :breadcrumbs="[['Deletion requests', route('platform.console.deletions')], [$tenant->school_code, null]]" />
    @include('platform-admin::partials.messages')

    @if ($gateOpen)
        <x-alt.alert type="warning" title="Legal retention not yet confirmed (EV-01, EV-24)" class="mb-4" data-ev01-banner>
            Category 2 data is never deleted until AfroLandTech's legal counsel sets the retention periods.
            Category 1 data whose legal retention AfroLandTech has not verified is kept too (Q-134).
            @if ($academicBlocked) Deletion of academic records is BLOCKED: they are kept with Category 2 in the restricted archive. @else This is a local or test environment: academic records would be deleted here only; everywhere else they stay blocked while EV-01 is open. @endif
        </x-alt.alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Request and approvals">
            <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]" data-request>
                <dt class="font-semibold">Raised</dt><dd>{{ $date($request->raised_at) }} (by the lifecycle scheduler)</dd>
                <dt class="font-semibold">Requested by</dt><dd>{{ $request->requester?->name ?? 'Not submitted yet' }}@if ($request->request_reason) · {{ $request->request_reason }}@endif</dd>
                <dt class="font-semibold">Pre-deletion backup</dt><dd data-backup>{{ $backup ? $label($backup->status).($backup->checksum_sha256 ? ' · SHA-256 '.substr($backup->checksum_sha256, 0, 16).'… · '.$backup->storage_ref : '') : 'Queued when the request is submitted' }}</dd>
                <dt class="font-semibold">Approvals</dt>
                <dd data-approvals>
                    @forelse ($request->approvals as $a)
                        <span class="block">{{ $label($a->decision) }} by {{ $a->approver->name }} as {{ $a->capacity === 'super_administrator' ? 'Platform Super Administrator' : 'deletion approver' }} · {{ $date($a->decided_at) }} · {{ $a->reason }}</span>
                    @empty
                        None yet. Needs a Platform Super Administrator and a holder of "approve tenant deletion".
                    @endforelse
                </dd>
                @if ($request->error)<dt class="font-semibold">Stopped</dt><dd class="text-danger">{{ $request->error }}</dd>@endif
                @if ($request->status === 'completed')<dt class="font-semibold">Verification</dt><dd data-verified>{{ $request->verified ? 'Verified: Category 1 data is gone; retained data is intact.' : 'Not verified' }}</dd>@endif
            </dl>
            @error('reason')<x-alt.alert type="danger" class="mt-2">{{ $message }}</x-alt.alert>@enderror
            @if ($request->status === 'raised' && $mayLifecycle)
                <x-alt.field.textarea name="reason" label="Reason for submitting" wire:model="reason" rows="2" />
                <x-alt.confirm class="mt-2" action="submit" title="Submit this deletion request?" text="The pre-deletion backup of the school database is taken. You will not be able to approve this request yourself." confirm-text="Yes, submit">Submit for approval</x-alt.confirm>
            @elseif ($request->status === 'awaiting_approval' && $mayDecide)
                <x-alt.field.textarea name="reason" label="Decision reason" wire:model="reason" rows="2" />
                <div class="mt-2 flex gap-2">
                    <x-alt.confirm action="decide" :args="[true]" title="Approve permanent deletion?" text="When both approvals are recorded and the backup has succeeded, Category 1 data of this one school is permanently deleted. This cannot be undone." confirm-text="Yes, approve" danger>Approve deletion</x-alt.confirm>
                    <x-alt.confirm action="decide" :args="[false]" title="Reject this deletion?" text="Nothing is deleted; the school stays pending deletion." confirm-text="Yes, reject" variant="secondary">Reject</x-alt.confirm>
                </div>
            @elseif ($request->status === 'awaiting_approval' && $isRequester)
                <p class="mt-2 text-sm text-ink-muted">You submitted this request, so two other people must decide it.</p>
            @elseif (in_array($request->status, ['rejected', 'failed'], true) && $mayLifecycle && $tenant->status->value === 'pending_deletion')
                <x-alt.button class="mt-2" variant="secondary" wire:click="raiseAgain">Raise a new request</x-alt.button>
            @endif
        </x-alt.card>

        <x-alt.card title="Data classification (§9.10.4)">
            <ul class="flex flex-col gap-1 text-sm" data-classification>
                @php
                    $names = fn (array $objects) => implode(', ', array_map(fn ($o) => explode(':', $o, 2)[1], $objects)) ?: 'none';
                    $groups = [
                        'Category 1, retention verified — deleted' => $summary['purged'] ?? [],
                        'Category 1, legal retention not yet verified — kept (Q-134)' => $summary['retained_unverified'] ?? [],
                        'Academic records — kept while EV-01 is open' => $summary['retained_gate'] ?? [],
                        'Category 2 — kept in the restricted archive' => $summary['categories'][2] ?? [],
                        'Category 3 — backups, kept under the backup retention policy, never downloadable' => $summary['categories'][3] ?? [],
                    ];
                @endphp
                @foreach ($groups as $title => $objects)
                    <li class="font-semibold">{{ $title }} ({{ count($objects) }})</li>
                    <li class="text-ink-muted">{{ $names($objects) }}</li>
                @endforeach
            </ul>
        </x-alt.card>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Lifecycle history">
            <ul class="flex flex-col gap-1 text-sm">
                @foreach ($history as $h)
                    <li>{{ $date($h->changed_at) }} · {{ $h->from_status ? $label($h->from_status->value) : '—' }} → {{ $label($h->to_status->value) }} · {{ $h->reason }}</li>
                @endforeach
            </ul>
        </x-alt.card>
        <x-alt.card title="Export records">
            <ul class="flex flex-col gap-1 text-sm" data-export-records>
                @foreach ($exports as $e)
                    <li>{{ $date($e->created_at) }} · {{ $label($e->trigger->value) }} · {{ $label($e->status) }}</li>
                @endforeach
                @foreach ($structured as $s)
                    <li>{{ $date($s->requested_at) }} · school structured export ({{ $label($s->offer_stage) }}) · {{ $label($s->status) }} · {{ $s->downloads }} download(s)</li>
                @endforeach
                @if ($exports->isEmpty() && $structured->isEmpty())<li class="text-ink-muted">None.</li>@endif
            </ul>
        </x-alt.card>
    </div>

    @if ($evidence)
        <x-alt.card title="Deletion evidence package (EV-01)" class="mt-4">
            <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]" data-evidence>
                <dt class="font-semibold">Recorded</dt><dd>{{ $date($evidence->recorded_at) }} · format {{ $evidence->format_version }}</dd>
                <dt class="font-semibold">SHA-256</dt><dd class="break-all font-mono">{{ $evidence->sha256 }}</dd>
                <dt class="font-semibold">Contents</dt><dd>Cancellation history, approvals, backup reference, classification, deletion manifest, deleted and retained objects, timestamps, verification, failures and the final audit reference. Immutable; kept centrally after the school database is closed.</dd>
            </dl>
        </x-alt.card>
    @endif

    @if ($request->auditEntries->isNotEmpty())
        <x-alt.card title="Deletion audit log" class="mt-4">
            <ul class="flex flex-col gap-1 text-sm" data-deletion-audit>
                @foreach ($request->auditEntries as $e)
                    <li>{{ $e->object }} · category {{ $e->category }} · {{ $label($e->action) }}@if ($e->rows_before !== null) · rows {{ $e->rows_before }} → {{ $e->rows_after }}@endif @if ($e->files_removed !== null) · files removed {{ $e->files_removed }}@endif · {{ $e->verified ? 'verified' : 'NOT verified' }}</li>
                @endforeach
            </ul>
        </x-alt.card>
    @endif
</div>
