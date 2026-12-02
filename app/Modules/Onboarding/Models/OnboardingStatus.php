<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

/**
 * Onboarding record life (Prompt 12 task 1, §8.5 Figure 6): Draft → Submitted → Approved → Provisioning → Provisioned,
 * or Rejected. A public application (Prompt 33, §15.7) only ever creates a Draft: nothing but an approval by a
 * different authorized person leads to provisioning (PLT-02).
 */
enum OnboardingStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Provisioning = 'provisioning';
    case Provisioned = 'provisioned';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Waiting for approval',
            self::Approved => 'Approved',
            self::Provisioning => 'Setting up',
            self::Provisioned => 'Set up',
            self::Rejected => 'Rejected',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Submitted, self::Provisioning => 'warning',
            self::Approved, self::Provisioned => 'success',
            self::Rejected => 'danger',
        };
    }

    public function editable(): bool
    {
        return $this === self::Draft;
    }
}
