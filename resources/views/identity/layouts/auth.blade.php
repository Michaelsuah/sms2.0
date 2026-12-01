{{-- Layout of the sign-in, two-step login and password screens (Prompt 06), restyled with the AfroLandTech library
     in Prompt 09: delegates to <x-alt.layout.auth>. --}}
<x-alt.layout.auth :title="$title ?? 'Sign in'">{{ $slot }}</x-alt.layout.auth>
