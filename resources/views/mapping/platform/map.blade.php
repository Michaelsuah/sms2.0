<div class="flex flex-col gap-6">
    <x-alt.page-header title="School Network Map"
        description="Every participating school at its location in force. Points that are not verified yet are marked; nothing here is public (§8.8.1). If the map cannot load, use the list."
        :breadcrumbs="[['Platform console', route('platform.console.schools')], ['School Network Map', null]]" />
    @include('platform-admin::partials.messages')
    @if ($canVerify)
        <p><a class="alt-link" href="{{ route('platform.map.verifications') }}">Locations waiting for verification</a></p>
    @endif
    @include('mapping::partials.filters', ['options' => $options, 'clearUrl' => route('platform.map.index')])
    @include('mapping::partials.map', ['geoUrl' => $geoUrl, 'styleUrl' => $styleUrl, 'query' => $query, 'unverified' => true])
    @include('mapping::partials.list', ['rows' => $rows, 'platform' => true])
</div>
