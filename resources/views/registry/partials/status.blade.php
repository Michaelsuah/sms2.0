@if (($status instanceof \App\Modules\Registry\Models\RegistryStatus ? $status->value : $status) === 'active')
    <x-alt.badge status="success">Active</x-alt.badge>
@else
    <x-alt.badge status="neutral">Inactive</x-alt.badge>
@endif
