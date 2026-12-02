{{-- EV-05 safe interim label, then the result of the last action. --}}
<x-alt.alert type="info" title="AfroLandTech-maintained registry" class="mb-4" data-ev05>
    Counties, districts and codes are maintained by AfroLandTech. They are not yet compared with the official Liberian
    county and education-district lists (EV-05), so they are not an official list.
</x-alt.alert>
@if ($notice)
    <x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>
@endif
@foreach ($warnings as $warning)
    <x-alt.alert type="warning" title="Needs your attention" class="mb-4" data-registry-warning>{{ $warning }}</x-alt.alert>
@endforeach
@error('form')<x-alt.alert type="danger" class="mb-4">{{ $message }}</x-alt.alert>@enderror
