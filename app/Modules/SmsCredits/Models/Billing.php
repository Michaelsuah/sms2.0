<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

/**
 * Who pays for an SMS (§12.5, §12.6, D6-3, D18-2). School: the school's own balance. Platform: the AfroLandTech
 * platform account (governance users, applicants, lifecycle and feature notices). PlatformSecurity: sign-in codes and
 * password resets, charged to the platform account and never blocked (D6-3), even below zero (D18-2).
 */
enum Billing: string
{
    case School = 'school';
    case Platform = 'platform';
    case PlatformSecurity = 'platform_security';

    public function usesPlatformAccount(): bool
    {
        return $this !== self::School;
    }
}
