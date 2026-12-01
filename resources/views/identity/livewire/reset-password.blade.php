<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Choose a new password</h1>
    <p class="mb-4 text-base text-ink-muted">Use at least {{ $minLength }} characters. A short sentence that only you would know works well.</p>
    @include('identity::partials.form-error')
    <form wire:submit="submit" novalidate>
        @include('identity::partials.field', ['name' => 'password', 'label' => 'New password', 'type' => 'password', 'autocomplete' => 'new-password'])
        @include('identity::partials.field', ['name' => 'password_confirmation', 'label' => 'Type the new password again', 'type' => 'password', 'autocomplete' => 'new-password'])
        @include('identity::partials.button', ['text' => 'Save new password'])
    </form>
</div>
