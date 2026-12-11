<div>
    <x-alt.page-header title="SMS credits" description="How many SMS credits your school has, how they were used and where they came from. Credits never expire." />
    @error('form')<x-alt.alert type="danger" class="mb-4">{{ $message }}</x-alt.alert>@enderror
    @if ($notice)<x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>@endif

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-summary>
        <x-alt.stat-card label="Balance" :value="number_format($summary['balance'])" icon="wallet" :hint="$summary['balance'] < 0 ? 'Below zero after Emergency SMS: taken back from your next credits' : null" data-balance="{{ $summary['balance'] }}" />
        <x-alt.stat-card label="Available to send" :value="number_format(max(0, $summary['available']))" icon="send" :hint="$summary['reserved'] > 0 ? number_format($summary['reserved']).' set aside for messages being sent or scheduled' : null" />
        <x-alt.stat-card label="Emergency allowance this term" :value="$summary['emergency_allowance'] === null ? 'No current term' : number_format($summary['emergency_used']).' of '.number_format($summary['emergency_allowance']).' used'" icon="triangle-alert" :hint="$summary['term']" />
        <x-alt.stat-card label="Emergency credits still owed" :value="number_format($summary['emergency_owed'])" icon="history" hint="Taken back from your next allocation" />
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-alt.card title="Usage">
            <div class="mb-3 grid gap-3 sm:grid-cols-3">
                <x-alt.field.select name="by" label="Group by" wire:model.live="by" :options="['module' => 'Part of the system', 'user' => 'Person', 'date' => 'Day']" />
                <x-alt.field.date name="from" label="From" wire:model.live="from" />
                <x-alt.field.date name="to" label="To" wire:model.live="to" />
            </div>
            @if ($usage === [])
                <p class="text-sm text-ink-muted">No credits were used in these dates.</p>
            @else
                <table class="w-full text-left text-sm" data-usage>
                    <thead><tr><th class="py-1">{{ ['module' => 'Part of the system', 'user' => 'Person', 'date' => 'Day'][$by] ?? 'Group' }}</th><th class="text-right">Credits</th></tr></thead>
                    <tbody>@foreach ($usage as $u)<tr class="border-t border-line"><td class="py-1">{{ str_replace('_', ' ', $u['key']) }}</td><td class="text-right">{{ number_format($u['credits']) }}</td></tr>@endforeach</tbody>
                </table>
            @endif
        </x-alt.card>

        <x-alt.card title="Low-balance alert" description="You are told by notice and email when the balance falls to this number.">
            <form wire:submit="saveThreshold" class="flex items-end gap-2">
                <div class="grow"><x-alt.field.input name="threshold" label="Alert me at (credits)" inputmode="numeric" wire:model="threshold" help="Leave empty for no alert." /></div>
                <x-alt.button type="submit" :disabled="! $writable">Save</x-alt.button>
            </form>
        </x-alt.card>
    </div>

    <x-alt.card title="Credits received and corrections" class="mt-4" description="Only AfroLandTech can add credits or correct the balance.">
        @if ($history->isEmpty())
            <p class="text-sm text-ink-muted">No credits have been allocated yet. Ask AfroLandTech for your first allocation.</p>
        @else
            <ul class="flex flex-col gap-1 text-sm" data-allocations>
                @foreach ($history as $e)
                    <li class="border-t border-line py-1" data-entry="{{ $e->entry_type->value }}">
                        <span class="font-mono">{{ $e->occurred_at->setTimezone('Africa/Monrovia')->format('Y-m-d') }}</span> ·
                        {{ ['plan_allocation' => 'Plan credits', 'topup_allocation' => 'Top-up', 'adjustment' => 'Correction', 'refund' => 'Refund', 'emergency_recovery' => 'Emergency credits taken back'][$e->entry_type->value] ?? $e->entry_type->value }} ·
                        @if ($e->entry_type->value === 'emergency_recovery'){{ number_format((int) $e->recovered_quantity) }}@else{{ $e->quantity > 0 ? '+' : '' }}{{ number_format($e->quantity) }}@endif credits
                        @if ($e->reference)· Ref {{ $e->reference }}@endif
                        @if ($e->reason)<span class="block text-ink-muted">{{ $e->reason }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-alt.card>
</div>
