<div class="flex flex-col gap-6">
    <x-alt.page-header title="School map"
        description="Schools with a verified location within your assigned area. Only the school's name, code, area, category and levels are shown." />
    @include('mapping::partials.filters', ['options' => $options, 'clearUrl' => route('governance.map')])
    @include('mapping::partials.map', ['geoUrl' => $geoUrl, 'styleUrl' => $styleUrl, 'query' => $query])
    @include('mapping::partials.list', ['rows' => $rows, 'platform' => false])
</div>
