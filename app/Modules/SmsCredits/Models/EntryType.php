<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

/**
 * The SMS credit ledger entry types of §12.5 Table 74 (SMS-01). There is deliberately NO expiry type: credits never
 * expire (D-29, Version 1.4 withdrew the Version 1.3 expiry entry). A test asserts that no case is about expiry.
 * Reservations are not ledger entries: they live in sms_reservations and become consumption on send (ADR 0023 §3).
 */
enum EntryType: string
{
    case PlanAllocation = 'plan_allocation';
    case TopupAllocation = 'topup_allocation';
    case Adjustment = 'adjustment';
    case Consumption = 'consumption';
    case Refund = 'refund';
    case EmergencyUse = 'emergency_use';
    case EmergencyRecovery = 'emergency_recovery';

    public function label(): string
    {
        return match ($this) {
            self::PlanAllocation => 'Plan allocation',
            self::TopupAllocation => 'Top-up allocation',
            self::Adjustment => 'Adjustment',
            self::Consumption => 'Messages sent',
            self::Refund => 'Refund',
            self::EmergencyUse => 'Emergency SMS beyond the balance',
            self::EmergencyRecovery => 'Emergency balance recovered',
        };
    }

    /** Allocations are the entries that recover a negative emergency balance (D-31). */
    public function isAllocation(): bool
    {
        return in_array($this, [self::PlanAllocation, self::TopupAllocation], true);
    }
}
