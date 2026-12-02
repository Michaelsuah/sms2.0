<div>
    <x-alt.page-header title="Monitoring" description="School database health and size, and backups. Uptime and error rates are in the monitoring dashboards (Prometheus and Alertmanager), with alerts by email." />
    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-alt.stat-card label="School databases" :value="(string) $databases->count()" icon="layers" />
        <x-alt.stat-card label="Not ready" :value="(string) $databases->filter(fn ($d) => $d->status->value !== 'ready')->count()" icon="triangle-alert" />
        <x-alt.stat-card label="Last successful backup" :value="$lastSuccess ? \Carbon\CarbonImmutable::parse($lastSuccess)->format('j M H:i').' UTC' : 'None yet'" icon="history" />
    </div>
    <x-alt.card title="School databases" class="mb-4">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm" data-db-health>
                <caption class="sr-only">School database health</caption>
                <thead><tr class="border-b-2 border-line-strong text-left"><th scope="col" class="p-2">School</th><th scope="col" class="p-2">Status</th><th scope="col" class="p-2">Schema</th><th scope="col" class="p-2 text-right">Size at last backup</th><th scope="col" class="p-2">Problem</th></tr></thead>
                <tbody>
                @foreach ($databases as $d)
                    <tr class="border-b border-line">
                        <td class="p-2 font-mono">{{ $d->tenant?->school_code ?? '—' }}</td>
                        <td class="p-2"><x-alt.badge :status="$d->status->value === 'ready' ? 'success' : 'warning'">{{ ucfirst($d->status->value) }}</x-alt.badge></td>
                        <td class="p-2 font-mono">{{ $d->schema_version ?? '—' }}</td>
                        <td class="p-2 text-right tabular-nums">@php($size = $backups->first(fn ($b) => $b->tenant_id === $d->tenant_id && $b->db_size_bytes !== null)?->db_size_bytes){{ $size !== null ? number_format($size / 1048576, 1).' MB' : '—' }}</td>
                        <td class="p-2">{{ $d->last_error ? 'Last operation failed at step '.($d->provisioning_step ?? 'unknown') : '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-alt.card>
    @if ($backups->isNotEmpty() || $drills->isNotEmpty())
        <div class="grid gap-4 lg:grid-cols-2">
            <x-alt.card title="Recent backups">
                <ul class="flex flex-col gap-1 text-sm" data-backups>
                    @foreach ($backups as $b)
                        <li><span class="font-mono">{{ $b->started_at->format('Y-m-d H:i') }}</span> {{ $b->kind }} {{ $b->database_name }} · {{ $b->status }}</li>
                    @endforeach
                </ul>
            </x-alt.card>
            <x-alt.card title="Restore history">
                <ul class="flex flex-col gap-1 text-sm" data-restores>
                    @forelse ($drills as $r)
                        <li><span class="font-mono">{{ $r->created_at->format('Y-m-d H:i') }}</span> {{ $r->status->value }} · {{ $r->reason }}</li>
                    @empty
                        <li class="text-ink-muted">No restores yet.</li>
                    @endforelse
                </ul>
            </x-alt.card>
        </div>
    @endif
</div>
