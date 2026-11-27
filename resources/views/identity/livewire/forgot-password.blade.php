<div>
    <h1 class="mb-2 text-2xl font-semibold">Reset your password</h1>
    @if ($sent)
        <p role="status" class="mb-6 rounded-md border-2 border-slate-700 bg-white p-3 text-base">{{ \App\Modules\Identity\Livewire\ForgotPassword::SENT }}</p>
    @else
        <p class="mb-4 text-base text-slate-700">We will send a link to the email address or phone number on your account.</p>
        @include('identity::partials.form-error')
        <form wire:submit="submit" novalidate>
            @if ($isSchool)
                @include('identity::partials.field', ['name' => 'schoolCode', 'label' => 'School code', 'autocomplete' => 'organization'])
            @endif
            @include('identity::partials.field', ['name' => 'identifier', 'label' => $isSchool ? 'Username, email or phone' : 'Email address', 'autocomplete' => 'username'])
            @include('identity::partials.button', ['text' => 'Send reset link'])
        </form>
    @endif
    <p class="mt-6 text-base"><a href="{{ $loginUrl }}" class="font-semibold text-blue-800 underline">Back to sign in</a></p>
</div>
