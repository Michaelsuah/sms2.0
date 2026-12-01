<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Notices;

use App\Modules\FeatureManagement\Runtime\FeatureState;
use Carbon\CarbonImmutable;

/**
 * Feature activation/deactivation notice to a school's administrators, with the plain-language impact summary
 * (§8.7.4, §12.6). Built centrally from catalog names only; no school data.
 */
final readonly class FeatureNotice
{
    public function __construct(
        public string $historyId,
        public string $featureKey,
        public string $featureName,
        public ?FeatureState $from,
        public FeatureState $to,
        public CarbonImmutable $effectiveAt,
        public string $reason,
    ) {}

    public function summary(): string
    {
        $when = $this->effectiveAt->format('j F Y, H:i').' UTC';
        $name = $this->featureName;

        $text = match ($this->to) {
            FeatureState::Active => "AfroLandTech has activated {$name} for your school from {$when}. Users with the right permissions can now use it.",
            FeatureState::ReadOnly => "AfroLandTech has made {$name} read-only for your school from {$when}. You can still view, print and export its records, but nobody can add or change anything. Its background work has stopped. Nothing has been deleted.",
            FeatureState::Inactive => "AfroLandTech has switched off {$name} for your school from {$when}. It no longer appears in menus and its background work has stopped. All its records are kept safe and nothing has been deleted. If you need a copy of the records, ask AfroLandTech for an export. If it is switched on again, everything will be available as before.",
            FeatureState::Scheduled => "AfroLandTech has scheduled {$name} to be activated for your school on {$when}.",
        };

        return $text.' Reason: '.$this->reason;
    }
}
