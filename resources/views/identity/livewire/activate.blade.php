<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Activate your account</h1>
    @include('identity::partials.form-error')
    @if ($purpose === null)
        <p class="mb-4 text-base text-ink-muted" data-testid="activation-invalid">
            This activation link is not valid or has expired. Each link works once. Ask your administrator to send a new one.
        </p>
    @elseif ($purpose === 'invitation')
        <p class="mb-4 text-base text-ink-muted">Welcome to AfroLandTech SMS. Choose your password (at least {{ $minLength }} characters). Next you will sign in and set up two-step login.</p>
        <form wire:submit="submit" novalidate>
            @include('identity::partials.field', ['name' => 'password', 'label' => 'Choose a password', 'type' => 'password', 'autocomplete' => 'new-password'])
            @include('identity::partials.field', ['name' => 'password_confirmation', 'label' => 'Type the password again', 'type' => 'password', 'autocomplete' => 'new-password'])
            @include('identity::partials.button', ['text' => 'Save password and continue'])
        </form>
    @else
        <p class="mb-4 text-base text-ink-muted">Your two-step login was reset by an administrator. Continue, then sign in with your password to set it up again.</p>
        <form wire:submit="submit" novalidate>
            @include('identity::partials.button', ['text' => 'Continue'])
        </form>
    @endif
</div>
