<div>
    <h1 class="mb-2 text-2xl font-semibold">{{ $title }}</h1>
    <p class="mb-6 text-base text-slate-700">
        @if ($isSchool)
            Enter your school code, then your username (or email) and password.
        @else
            Enter your work email address and password.
        @endif
    </p>

    @include('identity::partials.form-error')

    {{-- The browser creates a random installation ID once and sends it with the sign-in (§14.6.1). --}}
    <form wire:submit="login" novalidate
          x-data x-init="$wire.installationId = window.altDevice.id(); $wire.deviceMode = window.altDevice.mode(); $wire.appVersion = window.altDevice.appVersion()">
        @if ($isSchool)
            @include('identity::partials.field', ['name' => 'schoolCode', 'label' => 'School code', 'hint' => 'Your school gives you this code.', 'autocomplete' => 'organization'])
        @endif
        @include('identity::partials.field', ['name' => 'identifier', 'label' => $isSchool ? 'Username or email' : 'Email address', 'autocomplete' => 'username', 'type' => $isSchool ? 'text' : 'email'])
        @include('identity::partials.field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'autocomplete' => 'current-password'])
        @include('identity::partials.button', ['text' => 'Sign in'])
    </form>

    <p class="mt-6 text-base"><a href="{{ $forgotUrl }}" class="font-semibold text-blue-800 underline focus:outline-none focus:ring-2 focus:ring-blue-800">Forgot your password?</a></p>
</div>
