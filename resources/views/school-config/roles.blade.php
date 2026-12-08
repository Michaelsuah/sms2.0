<div>
    <x-alt.page-header title="Roles and permissions" description="A role is a set of permissions. AfroLandTech defines the permissions; your school decides which roles have them." />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    <div class="grid gap-4 lg:grid-cols-[18rem_1fr]">
        <x-alt.card title="Roles" :padded="true">
            <ul class="flex flex-col gap-1 text-sm" data-roles>
                @foreach ($roles as $r)
                    <li><button type="button" wire:click="select('{{ $r->key }}')" @class(['w-full rounded-control px-2 py-2 text-left', 'bg-brand-50 font-semibold' => $role?->key === $r->key]) data-role="{{ $r->key }}">
                        {{ $r->name }} <span class="text-ink-muted">({{ $r->permissions_count }}{{ $r->is_template ? ', template' : ', custom' }})</span>
                    </button></li>
                @endforeach
            </ul>
        </x-alt.card>

        <div class="flex flex-col gap-4">
            @if ($role)
                <x-alt.card :title="$role->name" :description="$role->requires_mfa ? 'Two-step login is required for this role.' : null">
                    @if ($role->permissions->isEmpty())
                        <p class="text-sm">This role has no permissions yet.</p>
                    @else
                        <ul class="flex flex-col gap-1 text-sm" data-held>
                            @foreach ($role->permissions->sortBy('key') as $p)
                                <li class="flex flex-wrap items-center gap-2"><span class="font-mono">{{ $p->key }}</span> <span class="text-ink-muted">{{ $p->description }}</span>
                                    @if ($p->segregated)<x-alt.badge status="warning">Segregated</x-alt.badge>@endif
                                    @if ($writable)<button type="button" class="text-danger-fg underline" wire:click="revoke('{{ $p->key }}')">remove</button>@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($writable)
                        <form wire:submit="grant" class="mt-4 flex flex-col gap-3" novalidate>
                            <x-alt.field.select-search name="permission" label="Add a permission" wire:model="permission" :options="$grantable" required />
                            <x-alt.field.input name="reason" label="Reason" wire:model="reason" required help="Segregated permissions (marked) and approval permissions cannot be added to a role you hold yourself." />
                            <div><x-alt.button type="submit" variant="secondary" icon="plus">Add permission</x-alt.button></div>
                        </form>
                    @endif
                </x-alt.card>
            @else
                <x-alt.empty-state title="Choose a role" description="Choose a role on the left to see its permissions." icon="shield" />
            @endif

            @if ($writable)
                <x-alt.card title="Create a role" description="A new role starts with no permissions.">
                    <form wire:submit="createRole" class="flex flex-col gap-3" novalidate>
                        <x-alt.field.input name="name" label="Role name" wire:model="name" required help="For example: Exams Officer." />
                        <x-alt.field.input name="reason" label="Reason" wire:model="reason" required />
                        <div><x-alt.button type="submit" icon="plus">Create role</x-alt.button></div>
                    </form>
                </x-alt.card>
            @endif

            <x-alt.card title="Permission catalog" description="Every permission a school role can have. Read-only: AfroLandTech maintains it.">
                <details><summary class="cursor-pointer font-semibold">Show all {{ $catalog->count() }} permissions</summary>
                    <ul class="mt-2 flex flex-col gap-1 text-sm" data-catalog>
                        @foreach ($catalog as $p)
                            <li><span class="font-mono">{{ $p->key }}</span> — {{ $p->description }}@if ($p->segregated) <x-alt.badge status="warning">Segregated</x-alt.badge>@endif @if ($p->requiresMfa) <x-alt.badge status="info" icon="shield-check">Two-step login</x-alt.badge>@endif</li>
                        @endforeach
                    </ul>
                </details>
            </x-alt.card>
        </div>
    </div>
</div>
