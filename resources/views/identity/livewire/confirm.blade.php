<div>
    <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Confirm it is you</h1>
    <p class="mb-4 text-base text-ink-muted">This action needs extra protection. Enter your password{{ $needsCode ? ' and a code from your authenticator app' : '' }}.</p>
    @include('identity::partials.form-error')
    <form wire:submit="confirm" novalidate>
        @include('identity::partials.field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'autocomplete' => 'current-password'])
        @if ($needsCode)
            @include('identity::partials.field', ['name' => 'code', 'label' => '6-digit code', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
        @endif
        @include('identity::partials.button', ['text' => 'Confirm'])
    </form>
    @if ($needsCode && $smsAvailable)
        <div class="mt-4">
            @if ($smsSent)
                <p role="status" class="text-base">We sent a code to the phone number on your account. Enter it above.</p>
            @else
                @include('identity::partials.button', ['type' => 'button', 'click' => 'sendSms', 'text' => 'Send me a code by text message', 'secondary' => true])
            @endif
        </div>
    @endif
</div>
