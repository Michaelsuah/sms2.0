@php
    $label = fn ($s) => ucfirst(str_replace('_', ' ', (string) $s));
    $date = fn ($d) => $d ? $d->setTimezone('Africa/Monrovia')->format('j M Y H:i') : '—';
    $size = fn ($b) => $b === null ? '—' : number_format($b / 1048576, 1).' MB';
@endphp
<div>
    <x-alt.page-header title="Tenant database exports" :description="'School code '.$tenant->school_code.' · one school per export, encrypted, checksummed (§19.1)'"
        :breadcrumbs="[['Platform console', route('platform.console.schools')], [$tenant->school_code, route('platform.console.school', ['code' => $tenant->school_code])], ['Exports', null]]" />
    @include('platform-admin::partials.messages')

    <x-alt.alert type="info" class="mb-4" data-raw-export-disabled>A raw database export is never given to a school: it stays disabled until AfroLandTech records the contract terms (D-47, EV-16). Schools receive their structured export.</x-alt.alert>

    @if ($mayRequest)
        <x-alt.card title="Request a manual export">
            <div class="grid gap-3 sm:grid-cols-2" data-request-export>
                <x-alt.field.select name="category" label="Reason category" :options="$categories" wire:model="category" />
                <x-alt.field.input name="expiryDays" :label="'Shorter expiry (days, at most '.$maxExpiry.'; leave empty to follow the backup retention policy)'" type="number" wire:model="expiryDays" />
                <div class="sm:col-span-2"><x-alt.field.textarea name="reason" label="Reason (mandatory)" wire:model="reason" rows="2" /></div>
                <x-alt.field.checkbox name="includeFiles" label="Include the school's file storage" wire:model="includeFiles" />
            </div>
            <x-alt.confirm class="mt-3" action="requestExport" title="Request this export?" text="It runs only after a different person approves it. The school's administrators and Principal are told within one business day, unless it is a legal hold or security investigation." confirm-text="Yes, request">Request export</x-alt.confirm>
        </x-alt.card>
    @endif

    <x-alt.card title="Export history" class="mt-4">
        @forelse ($jobs as $job)
            <div class="mb-3 rounded-control border border-line p-3 text-sm" wire:key="job-{{ $job->id }}" data-export="{{ $job->status }}">
                <p class="flex flex-wrap items-center gap-2">
                    <x-alt.badge :status="match ($job->status) { 'succeeded' => 'success', 'failed', 'rejected' => 'danger', 'pending_approval', 'queued', 'running' => 'warning', default => 'neutral' }">{{ $label($job->status) }}</x-alt.badge>
                    <span>{{ $label($job->trigger->value) }}</span><span>{{ $date($job->created_at) }}</span>
                    @if ($job->include_files)<span>with files</span>@endif
                </p>
                <dl class="mt-1 grid grid-cols-1 gap-x-3 sm:grid-cols-[10rem_1fr]">
                    @if ($job->reason)<dt class="font-semibold">Reason</dt><dd>{{ $categories[$job->reason_category] ?? '' }} · {{ $job->reason }}</dd>@endif
                    <dt class="font-semibold">Requested / approved by</dt><dd>{{ $job->requested_by ? ($names[$job->requested_by] ?? 'A platform user') : 'System' }} / {{ $job->approved_by ? ($names[$job->approved_by] ?? 'A platform user') : '—' }}</dd>
                    <dt class="font-semibold">Run</dt><dd>{{ $date($job->started_at) }} → {{ $date($job->finished_at) }} · {{ $size($job->size_bytes) }}</dd>
                    <dt class="font-semibold">SHA-256</dt><dd class="break-all font-mono">{{ $job->checksum_sha256 ?? '—' }}</dd>
                    <dt class="font-semibold">Storage reference</dt><dd class="font-mono">{{ $job->storage_ref ?? '—' }}</dd>
                    <dt class="font-semibold">Expires</dt><dd>{{ $job->expired_at ? 'Deleted '.$date($job->expired_at) : ($job->expires_at ? $date($job->expires_at) : 'Backup retention policy (removed by an operator)') }}</dd>
                    @if ($job->notice_suppressed)<dt class="font-semibold">School notice</dt><dd>Not sent ({{ $categories[$job->reason_category] ?? '' }}, D-46)</dd>@endif
                </dl>
                @error('decision-'.$job->id)<x-alt.alert type="danger" class="mt-2">{{ $message }}</x-alt.alert>@enderror
                @error('download-'.$job->id)<x-alt.alert type="danger" class="mt-2">{{ $message }}</x-alt.alert>@enderror
                @if ($job->status === 'pending_approval' && $mayApprove && $job->requested_by !== $me)
                    <x-alt.field.input :name="'decision.'.$job->id" label="Decision reason" wire:model="decision.{{ $job->id }}" />
                    <div class="mt-2 flex gap-2">
                        <x-alt.confirm action="approve" :args="[$job->id]" title="Approve this export?" text="The backup service exports this one school's database, encrypted and checksummed." confirm-text="Yes, approve">Approve</x-alt.confirm>
                        <x-alt.confirm action="reject" :args="[$job->id]" title="Reject this export?" text="Nothing is exported." confirm-text="Yes, reject" variant="secondary">Reject</x-alt.confirm>
                    </div>
                @elseif ($job->status === 'pending_approval')
                    <p class="mt-2 text-ink-muted">Waiting for a different person to approve it.</p>
                @endif
                @if ($mayRequest && $job->status === 'succeeded' && ! $job->expired_at)
                    <x-alt.button class="mt-2" variant="secondary" icon="download" wire:click="requestDownload('{{ $job->id }}')">Prepare a download</x-alt.button>
                @endif
                @if ($job->downloads->isNotEmpty())
                    <ul class="mt-2 flex flex-col gap-1" data-downloads>
                        @foreach ($job->downloads->sortByDesc('requested_at') as $d)
                            <li>Download {{ $label($d->status) }} · asked {{ $date($d->requested_at) }} by {{ $names[$d->requested_by] ?? 'a platform user' }}@if ($d->downloaded_at) · downloaded {{ $date($d->downloaded_at) }}@endif
                                @if ($d->status === 'ready' && $d->requested_by === $me)
                                    <x-alt.button variant="primary" icon="download" wire:click="download('{{ $d->id }}')">Download encrypted copy (once)</x-alt.button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @empty
            <p class="text-sm text-ink-muted">No exports of this school yet.</p>
        @endforelse
    </x-alt.card>

    <x-alt.card title="School's structured exports (§9.10.5)" class="mt-4">
        <ul class="flex flex-col gap-1 text-sm" data-structured-log>
            @forelse ($structured as $s)
                <li>{{ $date($s->requested_at) }} · {{ $label($s->offer_stage) }} · {{ $label($s->status) }} · {{ $s->downloads }} download(s)</li>
            @empty
                <li class="text-ink-muted">The school has not exported its data.</li>
            @endforelse
        </ul>
    </x-alt.card>
</div>
