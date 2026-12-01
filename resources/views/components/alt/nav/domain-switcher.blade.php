{{-- The Principal's switch between school and school reporting (§16.3, §30.2). Offered only when a verified link
     exists (ShellComposer); the switch route checks again and audits it. --}}
@props(['switch'])
<form method="POST" action="{{ $switch['url'] }}" data-domain-switch>
    @csrf
    <x-alt.button type="submit" variant="secondary" size="sm" icon="repeat">{{ $switch['label'] }}</x-alt.button>
</form>
