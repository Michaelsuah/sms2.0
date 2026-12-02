<div>
    <x-alt.page-header title="Governance assignments" description="Principal of a school, District Education Officer, County Education Officer and Ministry level (§8.6.4). Scope follows these records immediately." />
    @include('registry::partials.messages')

    <x-alt.card title="Vacant posts" description="Active districts without a District Education Officer and counties without a County Education Officer today." class="mb-6">
        @if ($vacancies === [])
            <p>Every active district and county has an officer.</p>
        @else
            <ul class="space-y-2" data-vacancies>
                @foreach ($vacancies as $v)
                    <li class="flex flex-wrap items-center gap-2">
                        <x-alt.badge status="warning">Vacant</x-alt.badge>
                        <span>{{ ucfirst($v['level']) }} <span class="font-mono">{{ $v['code'] }}</span> {{ $v['name'] }}</span>
                        @if ($v['acting_until'])<span class="text-sm text-ink-muted">— acting cover until {{ $v['acting_until'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-alt.card>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-alt.field.select name="filterRole" label="Role" wire:model.live="filterRole" :options="$roles" placeholder="All roles" />
                <x-alt.field.select name="show" label="Show" wire:model.live="show" :options="['current' => 'In effect today', 'future' => 'Starting later', 'ended' => 'Ended', 'all' => 'All']" placeholder="All" />
            </div>
            @if ($assignments->isEmpty())
                <x-alt.empty-state title="No assignments" description="Record the first assignment with the form." icon="users" />
            @else
                <ul class="space-y-3">
                    @foreach ($assignments as $a)
                        <li class="rounded-card border border-line bg-surface p-4" wire:key="a-{{ $a->id }}">
                            <p class="font-semibold">{{ $a->user->name }} — {{ $a->role->label() }} — {{ $a->targetLabel() }}
                                @if ($a->is_acting)<x-alt.badge status="info">Acting</x-alt.badge>@endif</p>
                            <p class="text-sm">From {{ $a->effective_from->toDateString() }} {{ $a->effective_to ? 'to '.$a->effective_to->toDateString() : '(no end date)' }}</p>
                            <p class="text-sm text-ink-muted">Reason: {{ $a->reason }}@if ($a->authorization_reference) · Authorization: {{ $a->authorization_reference }}@endif @if ($a->end_reason) · Ended: {{ $a->end_reason }}@endif</p>
                            @if ($a->effective_to === null || $a->effective_to->gte(now('UTC')->startOfDay()))
                                <details class="mt-2">
                                    <summary class="alt-link inline-flex min-h-touch cursor-pointer items-center">End this assignment</summary>
                                    <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                        <x-alt.field.date :name="'endDay.'.$a->id" label="Last day" wire:model="endDay.{{ $a->id }}" help="Leave empty for today." />
                                        <x-alt.field.input :name="'endReason.'.$a->id" label="Reason" wire:model="endReason.{{ $a->id }}" help="No personal or health details." />
                                    </div>
                                    @error('end.'.$a->id)<x-alt.alert type="danger" class="my-2">{{ $message }}</x-alt.alert>@enderror
                                    <x-alt.button variant="secondary" wire:click="end('{{ $a->id }}')" icon="circle-x">End the assignment</x-alt.button>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        <x-alt.card title="Record an assignment" description="The person needs a governance account. Acting scope always has an end date and goes to the next-level officer.">
            <form wire:submit="assign" class="space-y-3">
                @error('assign')<x-alt.alert type="danger">{{ $message }}</x-alt.alert>@enderror
                <x-alt.field.input name="email" label="Governance account email" type="email" wire:model="email" required />
                <x-alt.field.select name="role" label="Role" wire:model.live="role" :options="$roles" required />
                @if ($selectedRole && $selectedRole->level()->value !== 'national')
                    <x-alt.field.input name="target" :label="ucfirst($selectedRole->level()->value).' code'" wire:model="target" :help="'The '.$selectedRole->level()->value.' code, for example '.['school' => '06001001', 'district' => '06001', 'county' => '06'][$selectedRole->level()->value].'.'" required />
                @endif
                @if ($selectedRole?->needsAuthorizationReference())
                    <x-alt.field.input name="authorizationReference" label="Written authorization reference (D-70)" wire:model="authorizationReference" help="Required for Ministry-level users. Until the authorization exists, Ministry dashboards use demonstration data only (EV-06)." required />
                @endif
                <x-alt.field.date name="from" label="Effective from" wire:model="from" help="Leave empty for today." />
                <x-alt.field.date name="to" label="Effective to (optional)" wire:model="to" help="Required for acting scope." />
                <x-alt.field.checkbox name="acting" label="Temporary acting scope" wire:model="acting" help="For a vacant post, given to the next-level officer." />
                <x-alt.field.input name="reason" label="Reason" wire:model="reason" help="Kept in the history. Do not include personal or health details." required />
                <x-alt.button type="submit" icon="plus">Record the assignment</x-alt.button>
            </form>
        </x-alt.card>
    </div>
</div>
