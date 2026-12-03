<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Actions;

use App\Modules\Mapping\Models\CaptureMethod;
use Carbon\CarbonImmutable;

/**
 * A location as the maker submits it (§8.8.2): coordinates as typed or reported, how they were taken, the reported
 * accuracy, when they were taken (an offline capture is submitted later, §14.7), and whether the maker confirmed the
 * plausibility warnings they were shown.
 */
final readonly class LocationInput
{
    public function __construct(
        public string $latitude,
        public string $longitude,
        public CaptureMethod $method,
        public ?string $accuracyM = null,
        public ?CarbonImmutable $capturedAt = null,
        public bool $offline = false,
        public bool $warningsConfirmed = false,
        public ?string $note = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $method = CaptureMethod::tryFrom((string) ($data['method'] ?? '')) ?? CaptureMethod::Manual;
        $capturedAt = isset($data['captured_at']) && is_string($data['captured_at']) && $data['captured_at'] !== ''
            ? CarbonImmutable::parse($data['captured_at'])->utc() : null;
        $accuracy = $data['accuracy_m'] ?? null;

        return new self(
            trim((string) ($data['latitude'] ?? '')), trim((string) ($data['longitude'] ?? '')), $method,
            $accuracy === null || $accuracy === '' ? null : (string) $accuracy, $capturedAt, (bool) ($data['offline'] ?? false),
            (bool) ($data['confirm_warnings'] ?? false), isset($data['note']) && is_string($data['note']) ? $data['note'] : null,
        );
    }
}
