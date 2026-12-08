<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire;

use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Models\MapRelease;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** Base-map releases, read-only (D-62, AC3): source, date, version, size, checksum, attribution, status. Changed only by the runbook. */
#[Title('Map releases')]
final class MapReleasesPage extends ConsoleScreen
{
    protected function permissions(): array
    {
        return [MapAuthority::VIEW];
    }

    protected function featureKey(): string
    {
        return MapAuthority::FEATURE;
    }

    public function render(): View
    {
        return view('mapping::platform.releases', [
            'releases' => MapRelease::query()->orderByDesc('registered_at')->limit(50)->get(),
            'ev12Closed' => (bool) config('alt.mapping.public.ev12_closed'),
        ]);
    }
}
