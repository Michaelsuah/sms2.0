<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** Districts: list and filters by county, status and name or code (§8.5). Districts are added on their county's page. */
#[Title('Districts')]
final class DistrictsPage extends RegistryScreen
{
    public string $search = '';

    public string $county = '';

    public string $status = '';

    public function render(): View
    {
        $districts = District::query()->with('county:id,code,name')->withCount('registeredSchools')
            ->when($this->codeFilter($this->county, 2) !== '', fn ($q) => $q->whereHas('county', fn ($c) => $c->where('code', $this->county)))
            ->when(in_array($this->status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->likeTerm($this->search).'%')->orWhere('code', 'like', $this->likeTerm($this->search).'%')))
            ->orderBy('code')->limit(500)->get();

        return view('registry::livewire.districts', [
            'districts' => $districts,
            'counties' => County::query()->orderBy('code')->get(['code', 'name'])->mapWithKeys(fn ($c) => [$c->code => $c->code.' '.$c->name])->all(),
        ]);
    }
}
