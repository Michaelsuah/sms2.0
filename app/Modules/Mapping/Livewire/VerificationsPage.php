<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire;

use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * Locations waiting for verification (§8.8.2 Table 13, MAP-01, D-60). Verifiers (location.verify) verify or reject
 * with a reason; a capture's maker or onboarding contributor cannot (refused on the server, audited, security event).
 * Makers (onboarding.manage) see the queue to follow and withdraw their own captures.
 */
#[Title('Location verification')]
final class VerificationsPage extends ConsoleScreen
{
    /** @var array<string, string> location id => reason */
    public array $reasons = [];

    protected function permissions(): array
    {
        return [MapAuthority::VERIFY, MapAuthority::CAPTURE];
    }

    protected function featureKey(): string
    {
        return MapAuthority::FEATURE;
    }

    public function verify(string $id, SchoolLocations $locations): void
    {
        $this->requireWritable();
        $this->decide($id, fn (SchoolLocation $l, string $reason) => $locations->verify($this->actor(), $l, $reason), 'The location is verified and is now the school\'s location.');
    }

    public function reject(string $id, SchoolLocations $locations): void
    {
        $this->requireWritable();
        $this->decide($id, fn (SchoolLocation $l, string $reason) => $locations->reject($this->actor(), $l, $reason), 'The location is rejected. The previous verified location stays in force.');
    }

    public function withdraw(string $id, SchoolLocations $locations): void
    {
        $this->requireWritable();
        $this->decide($id, fn (SchoolLocation $l, string $reason) => $locations->withdraw($this->actor(), $l, $reason), 'Your capture is withdrawn.');
    }

    /** @param \Closure(SchoolLocation, string): mixed $action */
    private function decide(string $id, \Closure $action, string $done): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $location = preg_match('/^[0-9A-Za-z]{26}$/', $id) === 1 ? SchoolLocation::query()->find($id) : null;
        if ($location === null) {
            $this->addError('form', 'This location is no longer in the list.');

            return;
        }
        try {
            $action($location, trim($this->reasons[$id] ?? ''));
        } catch (LocationRefused $e) {
            $this->addError('reason-'.$id, $e->getMessage());

            return;
        } catch (AuthorizationException $e) {
            $this->addError('reason-'.$id, $e->getMessage());

            return;
        }
        unset($this->reasons[$id]);
        $this->notice = $done;
        $this->dispatch('alt-toast', type: 'success', message: $done);
    }

    public function render(SchoolLocations $locations): View
    {
        $pending = SchoolLocation::query()->with(['profile.school', 'correction'])->where('status', LocationStatus::Pending)->orderBy('submitted_at')->limit(100)->get();
        $actor = $this->actor();

        return view('mapping::platform.verifications', [
            'pending' => $pending,
            'canVerify' => $this->can(MapAuthority::VERIFY),
            'own' => $pending->mapWithKeys(fn (SchoolLocation $l) => [$l->id => $locations->isMakerOrContributor($actor, $l)])->all(),
            'isMaker' => $pending->mapWithKeys(fn (SchoolLocation $l) => [$l->id => $l->captured_by_domain === 'platform' && $l->captured_by === $actor->id])->all(),
        ]);
    }

    /** Distance in metres between the location in force and the proposal (haversine), to help the verifier. */
    public static function distance(?string $lat1, ?string $lon1, string $lat2, string $lon2): ?int
    {
        if ($lat1 === null || $lon1 === null) {
            return null;
        }
        $r = 6371000;
        $dLat = deg2rad((float) $lat2 - (float) $lat1);
        $dLon = deg2rad((float) $lon2 - (float) $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad((float) $lat1)) * cos(deg2rad((float) $lat2)) * sin($dLon / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
