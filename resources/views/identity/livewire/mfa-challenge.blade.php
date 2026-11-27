<div>
    <h1 class="mb-2 text-2xl font-semibold">Two-step login</h1>
    <p class="mb-4 text-base text-slate-700">
        @if ($useRecovery)
            Enter one of your recovery codes. Each code works only once.
        @else
            Open your authenticator app and enter the 6-digit code for AfroLandTech SMS.
        @endif
    </p>

    <form wire:submit="verify" novalidate>
        @include('identity::partials.field', $useRecovery
            ? ['name' => 'code', 'label' => 'Recovery code', 'autocomplete' => 'off']
            : ['name' => 'code', 'label' => '6-digit code', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
        @include('identity::partials.button', ['text' => 'Continue'])
    </form>

    <div class="mt-6 flex flex-col gap-3 text-base">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" wire:model.live="useRecovery" class="h-5 w-5">
            I lost my phone — use a recovery code
        </label>
        @if ($smsAvailable && ! $useRecovery)
            @if ($smsSent)
                <p role="status">We sent a code to the phone number on your account. Enter it above.</p>
            @else
                @include('identity::partials.button', ['type' => 'button', 'click' => 'sendSms', 'text' => 'Send me a code by text message', 'secondary' => true])
            @endif
        @endif
        <p>No phone and no recovery code? Ask your administrator to reset your two-step login.</p>
        <form method="POST" action="{{ $logoutUrl }}">@csrf
            <button type="submit" class="font-semibold text-blue-800 underline">Sign out</button>
        </form>
    </div>
</div>
