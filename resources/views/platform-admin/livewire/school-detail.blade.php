<div>
    <x-alt.page-header :title="$school->name" :description="'School code '.$school->code.($district ? ' · current district '.$district->label() : '')"
        :breadcrumbs="[['Platform console', route('platform.console.schools')], [$school->code, null]]" />
    @include('platform-admin::partials.messages')
    @if ($mayLifecycle || $mayExports)
        <div class="mb-4 flex flex-wrap gap-2" data-school-links>
            @if ($mayLifecycle)<x-alt.button variant="secondary" icon="history" :href="route('platform.console.school.lifecycle', ['code' => $school->code])">Lifecycle, cancellation and deletion</x-alt.button>@endif
            @if ($mayExports)<x-alt.button variant="secondary" icon="layers" :href="route('platform.console.school.exports', ['code' => $school->code])">Database exports</x-alt.button>@endif
        </div>
    @endif

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-school-summary>
        <x-alt.stat-card label="Status" :value="ucfirst(str_replace('_', ' ', $tenant->status->value))" icon="shield-check" />
        <x-alt.stat-card label="Database" :value="$database ? ucfirst($database->status->value) : 'Not created'" icon="layers" :hint="$database?->schema_version ? 'Schema '.$database->schema_version : null" />
        <x-alt.stat-card label="Active features" :value="(string) $activeFeatures" icon="toggle-right" :href="$mayFeatures ? route('platform.features.school', ['school' => $tenant->key]) : null" />
        <x-alt.stat-card label="Plan" :value="$tenant->plan_ref ?? 'No plan'" icon="list-checks" />
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Onboarding profile">
            @if ($profile)
                <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]" data-profile>
                    <dt class="font-semibold">Category</dt><dd>{{ $profile->category->name }}</dd>
                    <dt class="font-semibold">Levels</dt><dd>{{ implode(', ', $levels) }}</dd>
                    <dt class="font-semibold">Address</dt><dd>{{ $profile->address ?? '—' }}</dd>
                    <dt class="font-semibold">Location</dt><dd>{{ ucfirst($profile->location_status) }} (verified on the school map, Prompt 14)</dd>
                    <dt class="font-semibold">Estimated enrolment</dt><dd>{{ number_format($profile->estimated_enrolment) }} (planning estimate)</dd>
                    <dt class="font-semibold">Operating currency</dt><dd>{{ $profile->operating_currency }}</dd>
                    <dt class="font-semibold">Public profile</dt><dd>{{ ucfirst($profile->public_profile_status) }}</dd>
                    @if ($onboarding)<dt class="font-semibold">Onboarding record</dt><dd><a class="alt-link" href="{{ route('platform.onboarding.show', ['reference' => $onboarding->reference]) }}">{{ $onboarding->reference }}</a></dd>@endif
                </dl>
            @else
                <p class="text-sm text-ink-muted">This school was set up before onboarding profiles existed. It has no profile yet.</p>
            @endif
        </x-alt.card>

        <x-alt.card title="Principal">
            @if (! $contacts)
                <p class="text-sm text-ink-muted" data-contacts-hidden>Contact details are restricted. You do not have contact access.</p>
            @elseif ($principals->isEmpty())
                <p class="text-sm text-ink-muted">No Principal recorded.</p>
            @else
                <ul class="flex flex-col gap-2 text-sm" data-principal-history>
                    @foreach ($principals as $p)
                        <li class="rounded-control border border-line p-2">
                            <span class="font-semibold">{{ $p->name }}</span> · {{ $p->phone ?? 'no phone' }} · {{ $p->email ?? 'no email' }}
                            <span class="block text-ink-muted">From {{ $p->effective_from->format('j M Y') }}{{ $p->effective_to ? ' to '.$p->effective_to->format('j M Y') : ' (current)' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-alt.card>
    </div>

    <x-alt.card title="Change requests from the school" class="mt-4">
        @if ($changeRequests->isEmpty())
            <p class="text-sm text-ink-muted">No change requests.</p>
        @else
            <ul class="flex flex-col gap-3" data-change-requests>
                @foreach ($changeRequests as $cr)
                    <li class="rounded-control border border-line p-3" wire:key="cr-{{ $cr->id }}" data-change-request="{{ $cr->reference }}">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">{{ $cr->fieldLabel() }}</span><span class="font-mono text-sm">{{ $cr->reference }}</span>
                            <x-alt.badge :status="match ($cr->status) { 'applied' => 'success', 'declined' => 'danger', default => 'warning' }">{{ ucfirst($cr->status) }}</x-alt.badge>
                            <span class="text-sm text-ink-muted">{{ $cr->requested_at->format('j M Y H:i') }}</span>
                        </div>
                        @if ($contacts || $cr->field !== 'principal')
                            <p class="mt-1 text-sm">Asked for: {{ collect($cr->proposed)->map(fn ($v, $k) => $k.': '.(is_array($v) ? count($v).' item(s)' : $v))->implode('; ') ?: '—' }}</p>
                        @else
                            <p class="mt-1 text-sm text-ink-muted">The new Principal's details are restricted.</p>
                        @endif
                        @if ($cr->message)<p class="text-sm">Message: {{ $cr->message }}</p>@endif
                        @if ($cr->decision_reason)<p class="text-sm">Decision: {{ $cr->decision_reason }}</p>@endif
                        @if ($cr->status === 'submitted' && $mayDecide)
                            <div class="mt-2 flex flex-col gap-2">
                                <x-alt.field.input :name="'decision.'.$cr->id" label="Reason (the school sees it)" wire:model="decision.{{ $cr->id }}" />
                                @error('change-'.$cr->id)<x-alt.alert type="danger">{{ $message }}</x-alt.alert>@enderror
                                <div class="flex flex-wrap gap-2">
                                    <x-alt.confirm action="applyChange" :args="[$cr->id]" title="Apply this change?" text="The school's central profile changes and the old value is kept in its history." confirm-text="Yes, apply">Apply</x-alt.confirm>
                                    <x-alt.confirm action="declineChange" :args="[$cr->id]" title="Decline this request?" text="Nothing changes. The school sees your reason." confirm-text="Yes, decline" variant="secondary">Decline</x-alt.confirm>
                                </div>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-alt.card>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Support access">
            @if ($openSupport)
                <x-alt.alert type="warning" class="mb-3">You have an open support session until {{ $openSupport->expires_at->format('H:i') }} UTC.
                    <a class="alt-link" href="{{ route('platform.support.view', ['session' => $openSupport->id]) }}">Open it</a></x-alt.alert>
            @elseif ($maySupport)
                <form wire:submit="startSupport" class="mb-4 flex flex-col gap-3" novalidate>
                    <x-alt.field.textarea name="supportReason" label="Why do you need access?" wire:model="supportReason" rows="2" required
                        help="At least 10 characters. The school sees this reason in its own log." />
                    <x-alt.field.input name="supportMinutes" label="For how many minutes?" type="number" wire:model="supportMinutes" :help="'1 to '.$maxMinutes.' minutes. Access ends automatically.'" />
                    <div><x-alt.button type="submit" icon="eye">Start read-only support session</x-alt.button></div>
                </form>
            @endif
            @if ($supportLog->isEmpty())
                <p class="text-sm text-ink-muted">No support access to this school.</p>
            @else
                <ul class="flex flex-col gap-2 text-sm" data-support-log>
                    @foreach ($supportLog as $s)
                        <li class="rounded-control border border-line p-2">{{ $s->staff?->name ?? 'AfroLandTech staff' }} · {{ $s->started_at->format('j M Y H:i') }} to {{ ($s->ended_at ?? $s->expires_at)->format('H:i') }} UTC
                            · {{ $s->ended_at ? ($s->end_reason === 'expired' ? 'expired' : 'ended') : 'open' }}<span class="block text-ink-muted">Reason: {{ $s->reason }}</span></li>
                    @endforeach
                </ul>
            @endif
        </x-alt.card>

        <x-alt.card title="Status history">
            <ul class="flex flex-col gap-2 text-sm" data-status-history>
                @forelse ($statusHistory as $h)
                    <li>{{ $h->changed_at->format('j M Y H:i') }}: {{ $h->from_status?->value ?? 'new' }} → {{ $h->to_status->value }}{{ $h->reason ? ' ('.$h->reason.')' : '' }}</li>
                @empty
                    <li class="text-ink-muted">No status changes.</li>
                @endforelse
            </ul>
            @if ($database?->last_error)<x-alt.alert type="danger" class="mt-3">The last database operation failed. See the monitoring page.</x-alt.alert>@endif
        </x-alt.card>
    </div>

    @if ($audit->isNotEmpty() || $profileHistory->isNotEmpty())
        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <x-alt.card title="Platform audit history of this school">
                <ul class="flex flex-col gap-1 text-sm" data-school-audit>
                    @foreach ($audit as $e)
                        <li><span class="font-mono">{{ $e->occurred_at->format('Y-m-d H:i') }}</span> {{ $e->action }} · {{ $e->actor_display ?? $e->actor_type }}</li>
                    @endforeach
                </ul>
            </x-alt.card>
            <x-alt.card title="Profile history">
                <ul class="flex flex-col gap-1 text-sm" data-profile-history>
                    @foreach ($profileHistory as $h)
                        <li><span class="font-mono">{{ $h->changed_at->format('Y-m-d') }}</span> {{ $h->field }} · {{ $h->reason }}</li>
                    @endforeach
                </ul>
            </x-alt.card>
        </div>
    @endif
</div>
