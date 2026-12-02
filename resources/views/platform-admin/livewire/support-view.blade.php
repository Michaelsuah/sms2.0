<div>
    <x-alt.page-header :title="'Support session: school '.$record->tenant->school_code" description="Read-only. Everything you open here is recorded in AfroLandTech's log and in the school's own log." />
    @if ($ended !== null || $data === null)
        <x-alt.alert type="info" data-support-ended>{{ $ended ?? 'This support session has ended.' }}</x-alt.alert>
        <div class="mt-3"><x-alt.button variant="secondary" :href="route('platform.support.index')">Back to my support sessions</x-alt.button></div>
    @else
        <x-alt.alert type="warning" class="mb-4" data-support-open>Access ends at {{ $record->expires_at->format('H:i') }} UTC. Reason: {{ $record->reason }}</x-alt.alert>
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <x-alt.stat-card label="Setup steps done" :value="$data['progress']['done'].' of '.$data['progress']['total']" icon="list-checks" />
            <x-alt.stat-card label="Active staff accounts" :value="(string) ($data['staff']['active'] ?? 0)" icon="users" />
            <x-alt.stat-card label="Suspended staff accounts" :value="(string) ($data['staff']['suspended'] ?? 0)" icon="lock" />
        </div>
        <x-alt.card title="The school's recent log">
            <ul class="flex flex-col gap-1 text-sm" data-support-school-log>
                @forelse ($data['log'] as $e)
                    <li><span class="font-mono">{{ $e->occurred_at->format('Y-m-d H:i') }}</span> {{ $e->action }} ({{ $e->actor_type }})</li>
                @empty
                    <li class="text-ink-muted">Nothing recorded yet.</li>
                @endforelse
            </ul>
        </x-alt.card>
        <div class="mt-4"><x-alt.confirm action="end" title="End this support session?" text="Your access to the school stops now. The end is recorded in both logs." confirm-text="Yes, end it">End support session</x-alt.confirm></div>
    @endif
</div>
