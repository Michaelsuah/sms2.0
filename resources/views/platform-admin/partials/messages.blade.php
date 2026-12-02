@if ($notice)
    <x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>
@endif
@foreach ($warnings as $warning)
    <x-alt.alert type="warning" title="Needs your attention" class="mb-4">{{ $warning }}</x-alt.alert>
@endforeach
@error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror
