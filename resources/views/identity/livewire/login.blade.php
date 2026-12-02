<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">{{ $title }}</h1>
    <p class="mb-6 text-base text-ink-muted">
        @if ($isSchool)
            Enter your school code, then your username (or email) and password.
        @else
            Enter your work email address and password.
        @endif
    </p>

    @include('identity::partials.form-error')

    {{-- The browser creates a random installation ID once and sends it with the sign-in (§14.6.1). window.altDevice is
         inline in <head> (x-alt.device-script), so it never depends on the JavaScript bundle; the values are set at
         start-up and again just before each submit. --}}
    <form wire:submit="login" novalidate
          x-data="{ device() { if (! window.altDevice) { return; } $wire.installationId = window.altDevice.id(); $wire.deviceMode = window.altDevice.mode(); $wire.appVersion = window.altDevice.appVersion(); } }"
          x-init="device()" x-on:submit.capture="device()">
        @if ($isSchool)
            @include('identity::partials.field', ['name' => 'schoolCode', 'label' => 'School code', 'hint' => 'Your school gives you this code.', 'autocomplete' => 'organization'])
        @endif
        @include('identity::partials.field', ['name' => 'identifier', 'label' => $isSchool ? 'Username or email' : 'Email address', 'autocomplete' => 'username', 'type' => $isSchool ? 'text' : 'email'])
        @include('identity::partials.field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'autocomplete' => 'current-password'])
        @include('identity::partials.button', ['text' => 'Sign in'])
    </form>

    <p class="mt-6 text-base"><a href="{{ $forgotUrl }}" class="alt-link">Forgot your password?</a></p>
</div>
