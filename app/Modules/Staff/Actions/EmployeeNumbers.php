<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Classes\Support\RecordRefused;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Staff\Models\EmployeeNumberCounter;
use App\Modules\Staff\Models\StaffMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * School employee numbers (§10.10 "school-specific employee number (school-configured pattern, server-generated, never
 * reused)"; HR-01; ADR 0022 §2).
 *
 *  - Pattern tokens: {YEAR} (year of issue, optional, at most once) and {SEQ:n} (n = 3–6 digits, exactly once); other
 *    characters are letters, digits, "-", "/" and ".".
 *  - The counter belongs to the FRAME: the pattern with {YEAR} filled in and {SEQ:n} written as {SEQ}. A frame's
 *    counter only increases, so changing the pattern and back never issues a number twice, and widening {SEQ:n} keeps
 *    counting.
 *  - next() locks the counter FOR UPDATE inside the caller's school transaction (the one that inserts the staff
 *    record): no duplicates, and a failure rolls both back. The unique index on staff.employee_number is the backstop.
 *  - A number that does not fit the width is refused, never truncated.
 */
final class EmployeeNumbers
{
    public const SEQ_MIN = 3;

    public const SEQ_MAX = 6;

    public function __construct(private readonly SchoolSettings $settings) {}

    /** @return string|null an error message, or null when the pattern is valid */
    public static function validate(string $pattern): ?string
    {
        if ($pattern === '' || mb_strlen($pattern) > 32) {
            return 'Enter a pattern of at most 32 characters.';
        }
        if (preg_match_all('/\{SEQ:(\d)\}/', $pattern, $m) !== 1 || (int) $m[1][0] < self::SEQ_MIN || (int) $m[1][0] > self::SEQ_MAX) {
            return 'The pattern needs the running number exactly once, as {SEQ:3} to {SEQ:6}.';
        }
        if (substr_count($pattern, '{YEAR}') > 1) {
            return 'Use {YEAR} at most once.';
        }
        $rest = str_replace(['{YEAR}', $m[0][0]], '', $pattern);
        if (preg_match('/^[A-Za-z0-9\-\/.]*$/', $rest) !== 1) {
            return 'Besides {YEAR} and {SEQ:n}, use only letters, digits, "-", "/" and ".".';
        }

        return null;
    }

    /** What the next number would look like (for the settings screen); never reserves anything. */
    public static function example(string $pattern, int $value = 1, ?int $year = null): string
    {
        [$frame, $width] = self::frame($pattern, $year ?? (int) CarbonImmutable::now('UTC')->format('Y'));

        return str_replace('{SEQ}', str_pad((string) $value, $width, '0', STR_PAD_LEFT), $frame);
    }

    /** Creates the counter row OUTSIDE any transaction so next() only ever locks an existing row (no gap-lock deadlock). */
    public function prepare(): void
    {
        if (DB::connection('tenant')->transactionLevel() > 0) {
            return;
        }
        [$frame] = self::frame($this->settings->employeeNumberPattern(), $this->year());
        DB::connection('tenant')->table('employee_number_counters')->insertOrIgnore([
            'id' => (string) Str::ulid(), 'frame' => $frame, 'next_value' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
    }

    public function next(): string
    {
        $connection = DB::connection('tenant');
        if ($connection->transactionLevel() === 0) {
            throw new LogicException('Employee numbers are issued only inside the transaction that saves the staff record.');
        }
        $pattern = $this->settings->employeeNumberPattern();
        if (self::validate($pattern) !== null) {
            throw new RecordRefused('The employee number pattern in your settings is not valid. Correct it in Staff settings.');
        }
        [$frame, $width] = self::frame($pattern, $this->year());
        $lock = fn () => EmployeeNumberCounter::query()->where('frame', $frame)->lockForUpdate()->first();
        $counter = $lock();
        if ($counter === null) {
            $connection->table('employee_number_counters')->insertOrIgnore([
                'id' => (string) Str::ulid(), 'frame' => $frame, 'next_value' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $counter = $lock() ?? throw new LogicException('The employee number counter could not be created.');
        }

        // A number issued under another pattern can coincide with this frame's next value: skip it (counter moves on).
        for ($attempt = 0; $attempt < 1000; $attempt++) {
            $value = $counter->next_value;
            if (strlen((string) $value) > $width) {
                throw new RecordRefused("All {$width}-digit employee numbers of this pattern are used. Widen the running number in Staff settings, then try again.");
            }
            $counter->next_value = $value + 1;
            $number = str_replace('{SEQ}', str_pad((string) $value, $width, '0', STR_PAD_LEFT), $frame);
            if (! StaffMember::query()->where('employee_number', $number)->exists()) {
                $counter->save();

                return $number;
            }
        }

        throw new LogicException('No free employee number was found.');
    }

    /** @return array{0: string, 1: int} frame and width */
    private static function frame(string $pattern, int $year): array
    {
        preg_match('/\{SEQ:(\d)\}/', $pattern, $m);
        $width = (int) ($m[1] ?? 4);

        return [str_replace(['{YEAR}', $m[0] ?? '{SEQ:4}'], [(string) $year, '{SEQ}'], $pattern), $width];
    }

    private function year(): int
    {
        return (int) CarbonImmutable::now('UTC')->format('Y');
    }
}
