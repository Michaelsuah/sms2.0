<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Ledger;

/** Who caused a ledger entry: a platform administrator, a school user (sender) or the system. */
final readonly class LedgerActor
{
    public function __construct(public string $type, public ?string $id, public string $display)
    {
        if (! in_array($type, ['platform', 'school', 'system'], true)) {
            throw new \InvalidArgumentException('Unknown ledger actor type.');
        }
    }

    public static function system(string $display = 'System'): self
    {
        return new self('system', null, $display);
    }
}
