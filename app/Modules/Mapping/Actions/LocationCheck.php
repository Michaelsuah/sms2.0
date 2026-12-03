<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Actions;

/**
 * The result of validating one location (§8.8.2): the normalised coordinates (6 decimal places, DECIMAL(9,6)), errors
 * that refuse it, warnings the maker must confirm, and what the boundary check could say.
 */
final readonly class LocationCheck
{
    public const BOUNDARY_NOT_AVAILABLE = 'not_available';

    public const BOUNDARY_INSIDE = 'inside';

    /**
     * @param  array<string, string>  $errors  field => message
     * @param  list<string>  $warnings
     */
    public function __construct(
        public ?string $latitude,
        public ?string $longitude,
        public ?string $accuracyM,
        public array $errors,
        public array $warnings,
        public string $boundary,
    ) {}

    public function passes(): bool
    {
        return $this->errors === [];
    }
}
