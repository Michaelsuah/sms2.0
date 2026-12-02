<?php

declare(strict_types=1);

namespace App\Modules\Registry\Livewire;

use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Codes\CodeLimits;
use App\Modules\Registry\Models\County;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** Counties: list, filters and "Add a county" (§8.5). The code is generated; the administrator only types the name. */
#[Title('Counties')]
final class CountiesPage extends RegistryScreen
{
    public string $search = '';

    public string $status = '';

    public string $name = '';

    public function add(RegistryService $registry): void
    {
        if ($this->attempt(fn () => $registry->registerCounty($this->actor(), $this->name), 'County added. Its code was generated automatically.', 'name')) {
            $this->name = '';
        }
    }

    public function render(): View
    {
        $counties = County::query()->withCount('districts')
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->likeTerm($this->search).'%')->orWhere('code', trim($this->search))))
            ->when(in_array($this->status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $this->status))
            ->orderBy('code')->get();

        return view('registry::livewire.counties', ['counties' => $counties, 'max' => CodeLimits::COUNTIES, 'count' => County::query()->count()]);
    }
}
