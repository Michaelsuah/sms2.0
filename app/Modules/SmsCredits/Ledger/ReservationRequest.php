<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Ledger;

use App\Modules\SmsCredits\Models\Billing;
use App\Modules\SmsCredits\Terms\Term;
use Carbon\CarbonImmutable;

/** What the Notification Engine asks the ledger to hold for one message (SMS-02). $cost = segments × recipients. */
final readonly class ReservationRequest
{
    public function __construct(
        public ?string $tenantId,
        public string $messageRef,
        public Billing $billing,
        public string $sourceModule,
        public int $cost,
        public ?string $senderId = null,
        public bool $emergency = false,
        public ?Term $term = null,
        public ?CarbonImmutable $scheduledFor = null,
    ) {
        if ($cost < 1) {
            throw new \InvalidArgumentException('A reservation holds at least one credit.');
        }
        if ($billing === Billing::School && $tenantId === null) {
            throw new \InvalidArgumentException('School-billed SMS needs the school.');
        }
        if ($emergency && $billing !== Billing::School) {
            throw new \InvalidArgumentException('Only school SMS can be sent as Emergency SMS (D-31).');
        }
    }
}
