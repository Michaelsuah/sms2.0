<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Reset your password</h1>
    @if ($sent)
        <p role="status" class="mb-6 rounded-control border-2 border-line-strong bg-surface p-3 text-base">{{ \App\Modules\Identity\Livewire\ForgotPassword::SENT }}</p>
    @else
        <p class="mb-4 text-base text-ink-muted">We will send a link to the email address or phone number on your account.</p>
        @include('identity::partials.form-error')
        <form wire:submit="submit" novalidate>
            @if ($isSchool)
                @include('identity::partials.field', ['name' => 'schoolCode', 'label' => 'School code', 'autocomplete' => 'organization'])
            @endif
            @include('identity::partials.field', ['name' => 'identifier', 'label' => $isSchool ? 'Username, email or phone' : 'Email address', 'autocomplete' => 'username'])
            @include('identity::partials.button', ['text' => 'Send reset link'])
        </form>
    @endif
    <p class="mt-6 text-base"><a href="{{ $loginUrl }}" class="alt-link">Back to sign in</a></p>
</div>
