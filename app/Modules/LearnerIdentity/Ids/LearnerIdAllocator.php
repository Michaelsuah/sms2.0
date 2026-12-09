<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Ids;

use App\Modules\Registry\Codes\CodeAllocator;
use App\Modules\Registry\Codes\RegistryRefused;
use InvalidArgumentException;

/**
 * The AfroLandTech Learner ID, ALT-YEAR-NNNNNNNN (§10.2.2 A, D-08, D-52; LID-01).
 *
 * One network-wide sequence that never resets: a single code_counters row (scope learner_network/network) locked with
 * SELECT … FOR UPDATE by CodeAllocator inside the caller's central transaction, so concurrent registrations never get
 * the same number. YEAR is the year the learner joined the network and is informative only; the eight digits alone
 * are unique. The counter only moves forward, so an issued number (including a merged one) is never issued again. The
 * restore issuance hold (Q-023) applies, as for every code.
 */
final class LearnerIdAllocator
{
    public const SCOPE_TYPE = 'learner_network';

    public const SCOPE_ID = 'network';

    public function __construct(private readonly CodeAllocator $codes) {}

    /** @return array{0: string, 1: int} the Learner ID and its sequence number */
    public function next(int $joinYear): array
    {
        try {
            $number = $this->codes->next(self::SCOPE_TYPE, self::SCOPE_ID, 'The network learner number range is exhausted; AfroLandTech must be alerted.');
        } catch (RegistryRefused $e) {
            throw new LearnerIdentityRefused($e->getMessage(), previous: $e);
        }

        return [self::format($joinYear, $number), $number];
    }

    public static function format(int $joinYear, int $number): string
    {
        if ($joinYear < 2000 || $joinYear > 9999 || $number < 1 || $number > 99_999_999) {
            throw new InvalidArgumentException('A Learner ID needs a four-digit year and a number from 1 to 99999999.');
        }

        return sprintf('ALT-%04d-%08d', $joinYear, $number);
    }

    /** True for the exact stored format; used to validate a Learner ID typed by a registrar. */
    public static function isWellFormed(string $value): bool
    {
        return preg_match('/^ALT-\d{4}-\d{8}$/', $value) === 1;
    }

    /** Accepts the usual ways people write a Learner ID (lower case, spaces) and returns the stored format, or null. */
    public static function normalize(string $value): ?string
    {
        $value = strtoupper((string) preg_replace('/\s+/', '', $value));

        return self::isWellFormed($value) ? $value : null;
    }
}
