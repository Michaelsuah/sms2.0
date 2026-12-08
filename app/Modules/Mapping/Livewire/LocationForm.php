<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire;

use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Models\CaptureMethod;

/** The capture form fields shared by the platform capture and the school correction screens (§8.8.2). */
trait LocationForm
{
    public string $latitude = '';

    public string $longitude = '';

    public string $method = 'manual';

    public string $accuracy = '';

    public bool $confirm_warnings = false;

    public string $note = '';

    /** @var list<string> */
    public array $checkWarnings = [];

    protected function locationInput(): LocationInput
    {
        return new LocationInput($this->latitude, $this->longitude, CaptureMethod::tryFrom($this->method) ?? CaptureMethod::Manual,
            $this->accuracy === '' ? null : $this->accuracy, null, false, $this->confirm_warnings, $this->note === '' ? null : $this->note);
    }

    protected function resetLocationForm(): void
    {
        $this->reset(['latitude', 'longitude', 'accuracy', 'confirm_warnings', 'note', 'checkWarnings']);
        $this->method = 'manual';
    }

    /** @param array<string, string> $errors */
    protected function keepWarnings(array $errors): void
    {
        $this->checkWarnings = isset($errors['confirm_warnings']) ? [$errors['confirm_warnings']] : [];
    }
}
