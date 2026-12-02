<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Registry\Actions\CurrentDistrict;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;

/**
 * Schools: search and filter by county and CURRENT district (D-39), status, and name or code (§8.5 "search and filter
 * schools by county, district"). Category, level, tenant and subscription filters arrive with the onboarding profile
 * (Prompt 12, GEO-05). Schools are registered on their district's page.
 */
#[Title('Schools')]
final class SchoolsPage extends RegistryScreen
{
    public string $search = '';

    public string $county = '';

    public string $district = '';

    public string $status = '';

    public function render(): View
    {
        $schools = DB::connection('central')->table('schools as s')
            ->joinSub(CurrentDistrict::asOf(CarbonImmutable::now('UTC')), 'cur', 'cur.school_id', '=', 's.id')
            ->join('districts as d', 'd.id', '=', 'cur.district_id')
            ->when($this->codeFilter($this->county, 2) !== '', fn ($q) => $q->where('cur.county_code', $this->county))
            ->when($this->codeFilter($this->district, 5) !== '', fn ($q) => $q->where('cur.district_code', $this->district))
            ->when(in_array($this->status, ['active', 'inactive'], true), fn ($q) => $q->where('s.status', $this->status))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.name', 'like', '%'.$this->likeTerm($this->search).'%')->orWhere('s.code', 'like', $this->likeTerm($this->search).'%')))
            ->orderBy('s.code')->limit(500)
            ->get(['s.code', 's.name', 's.status', 'cur.district_code', 'd.name as district_name', 'cur.county_code']);

        return view('registry::livewire.schools', [
            'schools' => $schools,
            'counties' => County::query()->orderBy('code')->get(['code', 'name'])->mapWithKeys(fn ($c) => [$c->code => $c->code.' '.$c->name])->all(),
            'districts' => District::query()->when($this->codeFilter($this->county, 2) !== '', fn ($q) => $q->where('code', 'like', $this->county.'%'))
                ->orderBy('code')->get(['code', 'name'])->mapWithKeys(fn ($d) => [$d->code => $d->code.' '.$d->name])->all(),
        ]);
    }
}
