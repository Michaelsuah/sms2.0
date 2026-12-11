<div>
    <x-alt.page-header title="SMS credits" description="School SMS balances and use, allocations and corrections, alerts, and reconciliation against the SMS capacity AfroLandTech bought. Credits never expire." />
    @error('form')<x-alt.alert type="danger" class="mb-4">{{ $message }}</x-alt.alert>@enderror
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif

    <nav class="mb-4 flex flex-wrap gap-1 border-b-2 border-line" aria-label="Sections">
        @foreach ($tabs as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" class="rounded-t-control px-3 py-2 text-sm {{ $tab === $key ? 'border-b-2 border-brand-700 font-semibold text-brand-700' : 'text-ink-muted hover:text-ink' }}" @if ($tab === $key) aria-current="page" @endif data-tab="{{ $key }}">{{ $label }}</button>
        @endforeach
    </nav>

    @if (in_array($tab, ['balances', 'usage'], true))
        <div class="mb-4 grid gap-3 sm:grid-cols-4">
            <x-alt.field.select name="county" label="County" wire:model.live="county" :options="$counties" placeholder="Every county" />
            <x-alt.field.select name="district" label="District" wire:model.live="district" :options="$districts" placeholder="Every district" />
            <x-alt.field.input name="search" label="School name or code" wire:model.live.debounce.400ms="search" />
            @if ($tab === 'balances')
                <div class="flex items-end"><x-alt.field.checkbox name="pendingOnly" label="Only schools waiting for their first credits" wire:model.live="pendingOnly" /></div>
            @endif
        </div>
    @endif

    @if ($tab === 'balances')
        <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
            <x-alt.card title="Schools">
                @if ($balances->isEmpty())
                    <p class="text-sm text-ink-muted">No schools match.</p>
                @else
                    <table class="w-full text-left text-sm" data-balances>
                        <thead><tr><th class="py-1">School</th><th>County / district</th><th class="text-right">Balance</th><th class="text-right">Used (30 days)</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($balances as $b)
                                <tr class="border-t border-line" data-school="{{ $b->code }}">
                                    <td class="py-1">{{ $b->name }} <span class="font-mono text-xs text-ink-muted">{{ $b->code }}</span>
                                        @if ($b->pending_initial)<x-alt.badge status="warning">Initial allocation pending</x-alt.badge>@endif
                                    <td>{{ $b->county }} / {{ $b->district }}</td>
                                    <td class="text-right {{ (int) $b->balance < 0 ? 'text-danger-fg font-semibold' : '' }}" data-balance>{{ number_format((int) $b->balance) }}</td>
                                    <td class="text-right">{{ number_format((int) $b->used_30) }}</td>
                                    <td class="text-right">@if ($canAllocate)<x-alt.button variant="secondary" size="sm" wire:click="$set('picked', '{{ $b->tenant_id }}')">Allocate or correct</x-alt.button>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="mt-2">{{ $balances->links() }}</div>
                @endif
            </x-alt.card>

            @if ($canAllocate)
                <x-alt.card :title="$target === '' ? 'Allocate or correct' : $targetName">
                    @if ($target === '')
                        <p class="text-sm text-ink-muted">Choose a school in the list.</p>
                    @else
                        <form wire:submit="allocate" class="flex flex-col gap-3" data-allocate>
                            <x-alt.field.select name="kind" label="Type" wire:model="kind" :options="['plan' => 'Plan credits', 'topup' => 'Top-up']" />
                            <x-alt.field.input name="quantity" label="Credits" inputmode="numeric" wire:model="quantity" required />
                            <x-alt.field.input name="reference" label="Reference (agreement, invoice or receipt)" wire:model="reference" required />
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-alt.field.input name="amount" label="Agreed amount (optional)" inputmode="decimal" wire:model="amount" help="As agreed with the school. Nothing is priced by the system." />
                                <x-alt.field.select name="currency" label="Currency" wire:model="currency" :options="$currencies" placeholder="—" />
                            </div>
                            <x-alt.field.input name="note" label="Note (optional)" wire:model="note" />
                            <x-alt.button type="submit">Allocate credits</x-alt.button>
                        </form>
                        <form wire:submit="adjust" class="mt-4 flex flex-col gap-3 border-t border-line pt-4" data-adjust>
                            <x-alt.field.input name="adjustment" label="Correction (credits, + or −)" wire:model="adjustment" required />
                            <x-alt.field.textarea name="reason" label="Reason" wire:model="reason" rows="2" required help="Every correction is kept with its reason. Nothing is ever edited or deleted." />
                            <x-alt.button type="submit" variant="secondary">Record correction</x-alt.button>
                        </form>
                    @endif
                </x-alt.card>
            @endif
        </div>
    @elseif ($tab === 'usage')
        <x-alt.card title="Credits used">
            <div class="mb-3 grid gap-3 sm:grid-cols-3">
                <x-alt.field.select name="by" label="Group by" wire:model.live="by" :options="['module' => 'Part of the system', 'county' => 'County', 'district' => 'District', 'date' => 'Day']" />
                <x-alt.field.date name="from" label="From" wire:model.live="from" />
                <x-alt.field.date name="to" label="To" wire:model.live="to" />
            </div>
            @if ($usage === [])
                <p class="text-sm text-ink-muted">No credits were used in these dates.</p>
            @else
                <table class="w-full text-left text-sm" data-usage>
                    <thead><tr><th class="py-1">Group</th><th class="text-right">Messages</th><th class="text-right">Credits</th></tr></thead>
                    <tbody>@foreach ($usage as $u)<tr class="border-t border-line"><td class="py-1">{{ str_replace('_', ' ', $u['key']) }}</td><td class="text-right">{{ number_format($u['messages']) }}</td><td class="text-right">{{ number_format($u['credits']) }}</td></tr>@endforeach</tbody>
                </table>
            @endif
        </x-alt.card>
    @elseif ($tab === 'alerts')
        <x-alt.card title="Alerts">
            <ul class="flex flex-col gap-2 text-sm" data-alerts>
                @forelse ($alerts as $a)
                    <li class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-2" data-alert="{{ $a->kind }}">
                        <span><x-alt.badge :status="$a->acknowledged_at ? 'neutral' : 'warning'">{{ ['low_balance' => 'Low balance', 'unusual_consumption' => 'Unusual use', 'emergency_use' => 'Emergency SMS', 'platform_negative' => 'Platform account below zero'][$a->kind] ?? $a->kind }}</x-alt.badge>
                            <span class="font-mono">{{ $a->raised_at->setTimezone('Africa/Monrovia')->format('Y-m-d H:i') }}</span>
                            @foreach ((array) $a->details as $k => $v) · {{ str_replace('_', ' ', $k) }}: {{ $v }}@endforeach</span>
                        @unless ($a->acknowledged_at)<x-alt.button variant="secondary" size="sm" wire:click="acknowledge('{{ $a->id }}')">Mark as seen</x-alt.button>@endunless
                    </li>
                @empty
                    <li class="text-ink-muted">No alerts.</li>
                @endforelse
            </ul>
        </x-alt.card>
    @elseif ($tab === 'undelivered')
        <x-alt.card title="Accepted but not delivered" description="The network accepted these SMS but did not deliver them. They stay charged (D-30). Review each one: give goodwill credits back, or none.">
            <ul class="flex flex-col gap-2 text-sm" data-undelivered>
                @forelse ($undelivered as $u)
                    <li class="flex flex-wrap items-end justify-between gap-2 border-t border-line py-2">
                        <span>{{ $u->name ?? 'AfroLandTech platform message' }} @if ($u->code)<span class="font-mono text-xs">{{ $u->code }}</span>@endif · {{ $u->segments }} credit(s) · reported {{ $u->reported_at }}</span>
                        @if ($canAllocate)
                            <span class="flex items-end gap-2">
                                <span class="w-24"><x-alt.field.input name="goodwill" label="Give back" inputmode="numeric" wire:model="goodwill" /></span>
                                <span class="w-56"><x-alt.field.input name="reason" label="Reason" wire:model="reason" /></span>
                                <x-alt.button size="sm" wire:click="review('{{ $u->id }}')">Done</x-alt.button>
                            </span>
                        @endif
                    </li>
                @empty
                    <li class="text-ink-muted">Nothing to review.</li>
                @endforelse
            </ul>
        </x-alt.card>
    @elseif ($tab === 'capacity')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-alt.card title="Reconciliation">
                <dl class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm" data-reconciliation>
                    <dt>SMS capacity bought</dt><dd class="text-right">{{ number_format($reconciliation['purchased']) }}</dd>
                    <dt>Allocated to schools</dt><dd class="text-right">{{ number_format($reconciliation['allocated_schools']) }}</dd>
                    <dt>Allocated to the platform account</dt><dd class="text-right">{{ number_format($reconciliation['allocated_platform']) }}</dd>
                    <dt class="font-semibold">Not yet allocated</dt><dd class="text-right font-semibold {{ $reconciliation['unallocated'] < 0 ? 'text-danger-fg' : '' }}" data-unallocated>{{ number_format($reconciliation['unallocated']) }}</dd>
                    <dt>Used</dt><dd class="text-right">{{ number_format($reconciliation['used']) }}</dd>
                    <dt>Corrections (net)</dt><dd class="text-right">{{ number_format($reconciliation['adjustments']) }}</dd>
                    <dt>Refunds</dt><dd class="text-right">{{ number_format($reconciliation['refunds']) }}</dd>
                    <dt>Balances outstanding (all accounts)</dt><dd class="text-right">{{ number_format($reconciliation['outstanding_balances']) }}</dd>
                    <dt>Accounts whose cached balance did not match the ledger last night</dt><dd class="text-right">{{ $reconciliation['mismatched_accounts'] }}</dd>
                </dl>
                @if ($reconciliation['unallocated'] < 0)<x-alt.alert type="warning" class="mt-3">More credits were allocated than bought. Record the missing purchases, or check the allocations.</x-alt.alert>@endif
            </x-alt.card>
            <x-alt.card title="Record capacity bought">
                @if ($canAllocate)
                    <form wire:submit="recordCapacity" class="flex flex-col gap-3" data-capacity>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-alt.field.input name="capQuantity" label="SMS bought" inputmode="numeric" wire:model="capQuantity" required />
                            <x-alt.field.input name="capProvider" label="Provider" wire:model="capProvider" required />
                            <x-alt.field.date name="capDate" label="Date bought" wire:model="capDate" required />
                            <x-alt.field.input name="capReference" label="Invoice or order reference" wire:model="capReference" required />
                            <x-alt.field.input name="capAmount" label="Amount paid (optional)" inputmode="decimal" wire:model="capAmount" />
                            <x-alt.field.select name="capCurrency" label="Currency" wire:model="capCurrency" :options="$currencies" placeholder="—" />
                        </div>
                        <x-alt.button type="submit">Record purchase</x-alt.button>
                    </form>
                @endif
                <ul class="mt-3 flex flex-col gap-1 text-sm">
                    @foreach ($purchases as $p)<li class="border-t border-line py-1"><span class="font-mono">{{ $p->purchased_on->toDateString() }}</span> · {{ number_format($p->quantity) }} from {{ $p->provider }} · Ref {{ $p->reference }}</li>@endforeach
                </ul>
            </x-alt.card>
        </div>
    @elseif ($tab === 'platform')
        <div class="grid gap-4 lg:grid-cols-[1fr_2fr]">
            <x-alt.card title="AfroLandTech platform account" description="Pays for governance, applicant and lifecycle SMS, and for security SMS (sign-in codes), which are never refused.">
                <dl class="grid grid-cols-[1fr_auto] gap-x-3 text-sm" data-platform-account>
                    <dt>Balance</dt><dd class="text-right {{ $platform['balance'] < 0 ? 'text-danger-fg font-semibold' : '' }}">{{ number_format($platform['balance']) }}</dd>
                    <dt>Available</dt><dd class="text-right">{{ number_format(max(0, $platform['available'])) }}</dd>
                </dl>
                @if ($canAllocate)<x-alt.button variant="secondary" class="mt-3" wire:click="$set('picked', 'platform')">Allocate or correct</x-alt.button>@endif
            </x-alt.card>
            <x-alt.card title="Recent entries">
                <ul class="flex flex-col gap-1 text-sm">
                    @foreach ($platformEntries as $e)<li class="border-t border-line py-1"><span class="font-mono">{{ $e->occurred_at->setTimezone('Africa/Monrovia')->format('Y-m-d H:i') }}</span> · {{ str_replace('_', ' ', $e->entry_type->value) }} · {{ $e->quantity > 0 ? '+' : '' }}{{ number_format($e->quantity) }} @if ($e->source_module)· {{ $e->source_module }}@endif</li>@endforeach
                </ul>
            </x-alt.card>
        </div>
        @if ($canAllocate && $target === \App\Modules\SmsCredits\Admin\SmsCreditAdministration::PLATFORM)
            <x-alt.card title="Allocate or correct the platform account" class="mt-4">
                <form wire:submit="allocate" class="grid gap-3 sm:grid-cols-4 sm:items-end">
                    <x-alt.field.input name="quantity" label="Credits" inputmode="numeric" wire:model="quantity" />
                    <x-alt.field.input name="reference" label="Reference" wire:model="reference" />
                    <x-alt.field.select name="kind" label="Type" wire:model="kind" :options="['plan' => 'Plan credits', 'topup' => 'Top-up']" />
                    <x-alt.button type="submit">Allocate</x-alt.button>
                </form>
                <form wire:submit="adjust" class="mt-3 grid gap-3 sm:grid-cols-3 sm:items-end">
                    <x-alt.field.input name="adjustment" label="Correction (+ or −)" wire:model="adjustment" />
                    <x-alt.field.input name="reason" label="Reason" wire:model="reason" />
                    <x-alt.button type="submit" variant="secondary">Record correction</x-alt.button>
                </form>
            </x-alt.card>
        @endif
    @elseif ($tab === 'settings')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-alt.card title="Settings" description="Changes are kept with their reason.">
                <div class="flex flex-col gap-3" data-settings>
                    @foreach ($settingLabels as $key => $label)
                        <div class="flex items-end gap-2">
                            <div class="grow"><x-alt.field.input name="settings.{{ $key }}" :label="$label" inputmode="numeric" wire:model="settings.{{ $key }}" /></div>
                            @if ($canAllocate)<x-alt.button variant="secondary" wire:click="saveSetting('{{ $key }}')">Save</x-alt.button>@endif
                        </div>
                    @endforeach
                    <x-alt.field.input name="settingReason" label="Reason for the change" wire:model="settingReason" />
                </div>
            </x-alt.card>
            <x-alt.card title="Platform terms" description="Used for the emergency allowance when a school has no dated term in its calendar (D18-1).">
                @if ($canAllocate)
                    <form wire:submit="addTerm" class="grid gap-3 sm:grid-cols-3 sm:items-end" data-term>
                        <x-alt.field.input name="termLabel" label="Name" wire:model="termLabel" />
                        <x-alt.field.date name="termStart" label="Starts" wire:model="termStart" />
                        <x-alt.field.date name="termEnd" label="Ends" wire:model="termEnd" />
                        <x-alt.button type="submit">Add term</x-alt.button>
                    </form>
                @endif
                <ul class="mt-3 flex flex-col gap-1 text-sm">
                    @foreach ($terms as $t)<li class="border-t border-line py-1">{{ $t->label }}: {{ $t->starts_on->toDateString() }} – {{ $t->ends_on->toDateString() }}</li>@endforeach
                </ul>
            </x-alt.card>
        </div>
    @endif
</div>
