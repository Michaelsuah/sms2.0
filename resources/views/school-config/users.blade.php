<div>
    <x-alt.page-header title="Staff accounts" description="Give each staff member their own sign-in and only the roles they need." />
    @if ($notice)<x-alt.alert type="success" class="mb-4" data-notice>{{ $notice }}</x-alt.alert>@endif
    @error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror

    <div class="mb-4 max-w-sm"><x-alt.field.input name="search" label="Find a person" type="search" wire:model.live.debounce.400ms="search" /></div>

    <div class="overflow-x-auto rounded-control border border-line">
        <table class="w-full min-w-[40rem] text-left text-sm" data-staff>
            <caption class="sr-only">Staff accounts</caption>
            <thead class="bg-canvas"><tr><th class="p-2">Name</th><th class="p-2">Email</th><th class="p-2">Roles</th><th class="p-2">Status</th><th class="p-2"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @foreach ($users as $u)
                    <tr class="border-t border-line" data-user="{{ $u->email }}">
                        <td class="p-2 font-semibold">{{ $u->name }}</td>
                        <td class="p-2">{{ $u->email }}</td>
                        <td class="p-2">
                            @foreach ($u->roles as $r)
                                <span class="mr-1 inline-flex items-center gap-1">{{ $r->name }}
                                    @if ($writable && $canRoles && $u->id !== $me)<button type="button" class="text-danger-fg underline" wire:click="removeRole('{{ $u->id }}', '{{ $r->key }}')" aria-label="Remove {{ $r->name }} from {{ $u->name }}">remove</button>@endif;
                                </span>
                            @endforeach
                        </td>
                        <td class="p-2"><x-alt.badge :status="$u->status === 'active' ? 'success' : 'danger'">{{ $u->status === 'active' ? 'Active' : 'Suspended' }}</x-alt.badge></td>
                        <td class="p-2">
                            @if ($writable && $canAdminister && $u->id !== $me)
                                @if ($u->status === 'active')
                                    <x-alt.confirm action="suspend" :args="[$u->id]" :title="'Suspend '.$u->name.'?'" text="The person is signed out everywhere and cannot sign in until reinstated." confirm-text="Yes, suspend" danger variant="secondary">Suspend</x-alt.confirm>
                                @else
                                    <x-alt.button size="sm" variant="secondary" wire:click="reinstate('{{ $u->id }}')">Reinstate</x-alt.button>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-2">{{ $users->links() }}</div>

    @if ($writable)
        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <x-alt.card title="Invite a staff member" description="The person gets a link by email to choose their password. Roles that handle sensitive work require two-step login.">
                <form wire:submit="invite" class="flex flex-col gap-4" novalidate>
                    <x-alt.field.input name="name" label="Full name" wire:model="name" required />
                    <x-alt.field.input name="email" type="email" label="Email" wire:model="email" required />
                    <x-alt.field.input name="phone" type="tel" label="Phone (optional)" wire:model="phone" />
                    <x-alt.field.choice-group name="roles" label="Roles" type="checkbox" wire:model="roles" :options="$roleOptions" :selected="$roles" required />
                    <x-alt.field.textarea name="reason" label="Why does this person need access?" wire:model="reason" rows="2" required />
                    <div><x-alt.button type="submit" icon="send">Send invitation</x-alt.button></div>
                </form>
            </x-alt.card>
            @if ($canRoles)
                <x-alt.card title="Give a role to someone">
                    <form wire:submit="assignRole" class="flex flex-col gap-4" novalidate>
                        <x-alt.field.select name="target" label="Person" wire:model="target" :options="$users->getCollection()->where('id', '!=', $me)->pluck('name', 'id')->all()" required />
                        <x-alt.field.select name="role" label="Role" wire:model="role" :options="$roleOptions" required />
                        <x-alt.field.input name="reason" label="Reason" wire:model="reason" required />
                        <div><x-alt.button type="submit" variant="secondary" icon="user-plus">Give role</x-alt.button></div>
                    </form>
                </x-alt.card>
            @endif
        </div>
    @endif
</div>
