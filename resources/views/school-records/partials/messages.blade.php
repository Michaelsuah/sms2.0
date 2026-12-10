@if ($notice)<x-alt.alert type="success" class="mb-4">{{ $notice }}</x-alt.alert>@endif
@error('form')<x-alt.alert type="danger" class="mb-4" data-form-error>{{ $message }}</x-alt.alert>@enderror
@unless ($writable ?? true)
    <x-alt.alert type="warning" class="mb-4">This part of your school is read-only right now. You can look, but not change anything.</x-alt.alert>
@endunless
