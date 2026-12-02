<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;

/**
 * Platform-managed school categories and levels (§8.5 "not hardcoded", Prompt 12 task 2). AfroLandTech adds entries
 * (e.g. Community, Kindergarten) and switches them off; nothing is deleted, so existing profiles keep their values.
 */
#[Title('School categories and levels')]
final class ListsPage extends ConsoleScreen
{
    public string $newCategory = '';

    public string $newLevel = '';

    protected function permissions(): array
    {
        return [OnboardingAuthority::MANAGE];
    }

    public function addCategory(): void
    {
        $this->requireWritable();
        $this->add(SchoolCategory::class, 'newCategory', 'category');
    }

    public function addLevel(): void
    {
        $this->requireWritable();
        $this->add(SchoolLevel::class, 'newLevel', 'level');
    }

    public function toggle(string $list, string $id): void
    {
        $model = $list === 'level' ? SchoolLevel::class : SchoolCategory::class;
        $this->attempt(function () use ($model, $id, $list) {
            app(OnboardingAuthority::class)->require($this->actor(), OnboardingAuthority::MANAGE);
            $entry = $model::query()->findOrFail($id);
            $entry->forceFill(['is_active' => ! $entry->is_active])->save();
            app(AuditLogger::class)->record('onboarding.'.$list.'_'.($entry->is_active ? 'activated' : 'deactivated'), $entry, after: ['key' => $entry->key], actor: AuditActor::fromUser($this->actor()));
        }, 'Saved.');
    }

    /** @param class-string<SchoolCategory|SchoolLevel> $model */
    private function add(string $model, string $property, string $list): void
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $this->{$property}));
        $ok = $this->attempt(function () use ($model, $name, $list) {
            app(OnboardingAuthority::class)->require($this->actor(), OnboardingAuthority::MANAGE);
            if ($name === '' || mb_strlen($name) > 80) {
                throw new OnboardingRefused('Enter a name of 1 to 80 characters.');
            }
            $key = Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(32, '')->toString();
            if ($key === '') {
                throw new OnboardingRefused('Use letters or digits in the name.');
            }
            try {
                $entry = new $model;
                $entry->forceFill(['key' => $key, 'name' => $name, 'is_active' => true, 'position' => (int) $model::query()->max('position') + 1])->save();
            } catch (UniqueConstraintViolationException) {
                throw new OnboardingRefused('An entry with this name already exists.');
            }
            app(AuditLogger::class)->record('onboarding.'.$list.'_added', $entry, after: ['key' => $key, 'name' => $name], actor: AuditActor::fromUser($this->actor()));
        }, 'Added.', $property);
        if ($ok) {
            $this->{$property} = '';
        }
    }

    public function render(): View
    {
        return view('platform-admin::livewire.lists', [
            'categories' => SchoolCategory::query()->ordered()->get(),
            'levels' => SchoolLevel::query()->ordered()->get(),
        ]);
    }
}
