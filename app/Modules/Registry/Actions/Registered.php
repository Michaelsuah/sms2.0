<?php

declare(strict_types=1);

namespace App\Modules\Registry\Actions;

use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Registry\Models\School;

/** A newly registered record and any near-limit warnings to show the administrator (§8.5). */
final readonly class Registered
{
    /** @param list<string> $warnings */
    public function __construct(public County|District|School $record, public array $warnings = []) {}
}
