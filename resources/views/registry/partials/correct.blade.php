{{-- Rename and deactivate/reactivate (§8.5): audited with a reason; the code never changes. --}}
<x-alt.card title="Correct the name or status" description="Every change is recorded with your reason. The code never changes.">
    <form wire:submit="rename" class="space-y-3">
        <x-alt.field.input name="newName" label="Name" wire:model="newName" required />
        <x-alt.field.input name="reason" label="Reason for the change" wire:model="reason" help="Kept in the history, for example: spelling corrected. Do not include personal or health details." required />
        <div class="flex flex-wrap gap-3">
            <x-alt.button type="submit" icon="pencil">Save the new name</x-alt.button>
            <x-alt.confirm :title="$active ? 'Deactivate '.$label.'?' : 'Reactivate '.$label.'?'"
                :text="$active ? 'No new records can be registered under it. It keeps its code, and nothing is deleted.' : 'New records can be registered under it again.'"
                action="toggleStatus" :danger="$active" variant="secondary" :icon="$active ? 'circle-x' : 'circle-check'">
                {{ $active ? 'Deactivate' : 'Reactivate' }}
            </x-alt.confirm>
        </div>
    </form>
</x-alt.card>
