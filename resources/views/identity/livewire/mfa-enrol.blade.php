<div>
    @if ($needsActivation)
        <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Open your activation link first</h1>
        <p class="mb-4 text-base text-ink-muted" data-testid="needs-activation">
            For your safety, two-step login on this account can only be set up after you open the activation link we sent to your
            email in this browser. Open the link, then sign in again. If the link has expired, ask your administrator to send a new one.
        </p>
        <form method="POST" action="{{ $logoutUrl }}">@csrf
            <button type="submit" class="alt-link text-base">Sign out</button>
        </form>
    @elseif ($recoveryCodes !== [])
        <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Save your recovery codes</h1>
        <p class="mb-4 text-base text-ink-muted">
            Two-step login is now on. If you lose your phone, each of these codes lets you sign in once.
            Write them down or print them and keep them somewhere safe. <strong>They are shown only this one time.</strong>
        </p>
        <ul class="mb-6 grid grid-cols-2 gap-2 rounded-control border-2 border-line-strong bg-surface p-4 font-mono text-lg" aria-label="Recovery codes" data-testid="recovery-codes">
            @foreach ($recoveryCodes as $recoveryCode)
                <li>{{ $recoveryCode }}</li>
            @endforeach
        </ul>
        @include('identity::partials.button', ['type' => 'button', 'click' => 'finish', 'text' => 'I have saved my codes — continue'])
    @else
        <h1 class="mb-2 text-2xl font-bold text-ink sm:text-3xl">Set up two-step login</h1>
        <p class="mb-4 text-base text-ink-muted">
            @if ($required)
                Your role needs two-step login. You must set it up before you can continue.
            @else
                Two-step login protects your account even if someone learns your password. It is optional for you.
            @endif
        </p>

        <ol class="mb-4 list-decimal space-y-2 pl-5 text-base">
            <li>Install an authenticator app on your phone (for example Google Authenticator or Microsoft Authenticator).</li>
            <li>In the app, add an account and scan this picture. If you cannot scan it, type the key shown under it.</li>
            <li>Enter the 6-digit code the app shows.</li>
        </ol>

        @if ($qr)
            <figure class="mb-4 rounded-control border-2 border-line bg-surface p-4">
                <div class="mx-auto w-48" role="img" aria-label="QR code for your authenticator app">{!! $qr !!}</div>
                <figcaption class="mt-3 text-center text-sm">Key: <span class="font-mono text-base tracking-wider" data-testid="manual-key">{{ $manualKey }}</span></figcaption>
            </figure>
        @endif

        <form wire:submit="{{ $smsSent ? 'confirmSms' : 'confirm' }}" novalidate>
            @include('identity::partials.field', ['name' => 'code', 'label' => $smsSent ? '6-digit code from the text message' : '6-digit code from the app', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
            @include('identity::partials.button', ['text' => 'Turn on two-step login'])
        </form>

        @if ($smsAvailable)
            <div class="mt-6 border-t-2 border-line pt-4">
                <p class="mb-2 text-base">No smartphone? Your administrator allows codes by text message.</p>
                @if ($smsSent)
                    <p role="status" class="mb-2 text-base">We sent a code to the phone number on your account. Enter it in the box above.</p>
                @else
                    @include('identity::partials.button', ['type' => 'button', 'click' => 'sendSms', 'text' => 'Send me a code by text message', 'secondary' => true])
                @endif
            </div>
        @endif

        <div class="mt-6 flex flex-col gap-3">
            @unless ($required)
                <a href="{{ $homeUrl }}" class="alt-link text-base">Skip for now</a>
            @endunless
            <form method="POST" action="{{ $logoutUrl }}">@csrf
                <button type="submit" class="alt-link text-base">Sign out</button>
            </form>
        </div>
    @endif
</div>
