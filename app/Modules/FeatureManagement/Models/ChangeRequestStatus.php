<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

enum ChangeRequestStatus: string
{
    case Open = 'open';
    case Approved = 'approved';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
}
