<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Geo;

use App\Modules\Tenancy\Models\TenantStatus;
use Illuminate\Validation\ValidationException;

/**
 * The visible map area and filters of a map or list request (§8.8.1 filters: county, district, school category,
 * education level, onboarding status, tenant status, location-verification status; §8.8.4 "Points are loaded for the
 * visible map area or the selected filters"). Validated strictly: unknown values are refused, never passed to SQL.
 */
final readonly class GeoFilters
{
    public const ONBOARDING = ['provisioned', 'submitted', 'approved', 'provisioning'];

    /** Location status on the map: "none" = no coordinates and nothing waiting for verification (review finding). */
    public const VERIFICATION = ['none', 'pending', 'verified', 'rejected'];

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}|null  $bbox  [minLon, minLat, maxLon, maxLat]
     */
    public function __construct(
        public ?array $bbox = null,
        public ?string $county = null,
        public ?string $district = null,
        public ?string $category = null,
        public ?string $level = null,
        public ?string $onboarding = null,
        public ?string $tenantStatus = null,
        public ?string $verification = null,
        public ?string $search = null,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromInput(array $input): self
    {
        $errors = [];
        $bbox = null;
        if (isset($input['bbox']) && $input['bbox'] !== '') {
            $parts = explode(',', (string) $input['bbox']);
            $numbers = array_map(fn ($p) => is_numeric(trim($p)) ? (float) trim($p) : null, $parts);
            if (count($parts) !== 4 || in_array(null, $numbers, true)
                || $numbers[0] < -180 || $numbers[2] > 180 || $numbers[1] < -90 || $numbers[3] > 90 || $numbers[0] > $numbers[2] || $numbers[1] > $numbers[3]) {
                $errors['bbox'] = 'bbox must be minLon,minLat,maxLon,maxLat in decimal degrees.';
            } else {
                /** @var array{0: float, 1: float, 2: float, 3: float} $bbox */
                $bbox = array_map(fn (float $n) => round($n, 4), $numbers);
            }
        }

        $pick = function (string $key, string $pattern) use ($input, &$errors): ?string {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '') {
                return null;
            }
            if (! is_string($value) || preg_match($pattern, $value) !== 1) {
                $errors[$key] = "Unknown {$key}.";

                return null;
            }

            return $value;
        };
        $oneOf = function (string $key, array $allowed) use ($input, &$errors): ?string {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '') {
                return null;
            }
            if (! is_string($value) || ! in_array($value, $allowed, true)) {
                $errors[$key] = "Unknown {$key}.";

                return null;
            }

            return $value;
        };

        $search = isset($input['q']) && is_string($input['q']) ? trim(mb_substr($input['q'], 0, 60)) : '';
        $filters = new self(
            $bbox,
            $pick('county', '/^\d{2}$/'),
            $pick('district', '/^\d{5}$/'),
            $pick('category', '/^[a-z0-9_]{1,40}$/'),
            $pick('level', '/^[a-z0-9_]{1,40}$/'),
            $oneOf('onboarding', self::ONBOARDING),
            $oneOf('tenant_status', array_map(fn (TenantStatus $s) => $s->value, TenantStatus::cases())),
            $oneOf('verification', [...self::VERIFICATION]),
            mb_strlen($search) >= 2 ? $search : null,
        );
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $filters;
    }

    /** @return array<string, mixed> normalised, for the cache key */
    public function toArray(): array
    {
        return ['bbox' => $this->bbox, 'county' => $this->county, 'district' => $this->district, 'category' => $this->category, 'level' => $this->level,
            'onboarding' => $this->onboarding, 'tenant_status' => $this->tenantStatus, 'verification' => $this->verification, 'q' => $this->search === null ? null : mb_strtolower($this->search)];
    }
}
