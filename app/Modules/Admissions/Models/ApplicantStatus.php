<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

/**
 * Admissions workflow (§10.2 "intake, application review, offer/rejection workflow"; §10.2.3 "an offer creates a
 * registration only when accepted"; STU-04): received → under review → offered → accepted; rejected from any open
 * status. Accepted applicants are registered through the Learner Identity flow.
 */
enum ApplicantStatus: string
{
    case Received = 'received';
    case UnderReview = 'under_review';
    case Offered = 'offered';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::UnderReview => 'Under review',
            self::Offered => 'Offer made',
            self::Accepted => 'Offer accepted',
            self::Rejected => 'Not admitted',
        };
    }

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Received => [self::UnderReview, self::Rejected],
            self::UnderReview => [self::Offered, self::Rejected],
            self::Offered => [self::Accepted, self::Rejected],
            self::Accepted, self::Rejected => [],
        };
    }

    public function isOpen(): bool
    {
        return $this->next() !== [];
    }
}
