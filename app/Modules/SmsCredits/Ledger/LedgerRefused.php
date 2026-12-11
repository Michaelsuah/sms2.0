<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Ledger;

use RuntimeException;

/** A plain-language refusal of a ledger change (allocation, adjustment, setting). */
final class LedgerRefused extends RuntimeException {}
