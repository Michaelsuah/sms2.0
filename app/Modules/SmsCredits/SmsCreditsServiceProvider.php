<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits;

use App\Support\Modules\ModuleServiceProvider;

/**
 * The central SMS credit ledger (Prompt 18; SMS-01–SMS-05, §12.5, D-29–D-32; ADR 0023): accounts, append-only ledger,
 * atomic reservations, the D-31 emergency allowance, capacity purchases, alerts and the platform console. Quantities
 * only; message content stays in each school's database (§9.2.1). Routes: routes/notifications.php.
 */
final class SmsCreditsServiceProvider extends ModuleServiceProvider
{
    public function moduleKey(): string
    {
        return 'sms-credits';
    }
}
