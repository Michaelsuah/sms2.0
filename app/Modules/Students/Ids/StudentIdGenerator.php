<?php

declare(strict_types=1);

namespace App\Modules\Students\Ids;

use App\Modules\Onboarding\Models\School\StudentIdSequence;
use App\Modules\Registry\Codes\StudentIdPrefix;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Issuance\IssuanceGuard;
use App\Support\Issuance\IssuanceOnHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The School-specific Student ID, CC-DD-SSSS-YY-NNNN (§10.2.2 B, D-52; LID-03; ADR 0021 §4).
 *
 *  - CC-DD-SSSS from the school's code AT ISSUE TIME (Prompt 10 StudentIdPrefix); later redistricting never changes
 *    an issued ID. The geographic parts are never widened.
 *  - YY: last two digits of the admission year at this school (the full year is stored on the student).
 *  - NNNN: the sequence of (prefix, admission year), from 1, locked FOR UPDATE inside the caller's school transaction
 *    (the same one that inserts the student, so a failure rolls both back: no gaps, no duplicates, never reused).
 *    Width from the school setting, for new IDs only; a number that does not fit is refused, never truncated.
 *  - Only ever issued on the server (§14.4.2). The restore issuance hold (Q-023) applies.
 */
final class StudentIdGenerator
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SchoolSettings $settings,
    ) {}

    /** The CC-DD-SSSS part for the resolved school now. */
    public function prefix(): string
    {
        $code = Tenant::query()->whereKey($this->context->requireTenantId())->value('school_code');
        if (! is_string($code)) {
            throw new StudentRefused('Your school has no school code yet, so Student IDs cannot be issued.');
        }

        return StudentIdPrefix::fromSchoolCode($code);
    }

    /**
     * Creates the (prefix, admission year) sequence row if it is missing, OUTSIDE any transaction (Prompt 16
     * concurrency test). next() then only ever locks an existing row: a locking read of a missing row takes a gap
     * lock, and two registrars starting a new admission year at the same moment deadlocked on the insert. Concurrent
     * calls are safe (insert-or-ignore on the unique key).
     */
    public function prepare(int $admissionYear): void
    {
        if (DB::connection('tenant')->transactionLevel() > 0 || $admissionYear < 2000 || $admissionYear > 2999) {
            return;
        }
        DB::connection('tenant')->table('student_id_sequences')->insertOrIgnore([
            'id' => (string) Str::ulid(), 'prefix' => $this->prefix(), 'admission_year' => $admissionYear, 'next_value' => 1,
            'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
    }

    /**
     * Refusals that can be known before anything is reserved centrally (review F16-5): a wrong admission year, no
     * school code, or an issuance hold. next() checks them again inside the school transaction.
     *
     * Every number of the configured width being used is NOT checked here: it is the one school-side refusal that can
     * still spend a Learner ID (the number stays with a pending registration and is never reissued, D-08), and the
     * Prompt 16 AC1 acceptance test uses it on purpose to prove exactly that. The registrar is told to widen the
     * number; a warning before the width is full is follow-up P16-F12.
     */
    public function assertCanIssue(int $admissionYear): void
    {
        if ($admissionYear < 2000 || $admissionYear > 2999) {
            throw new StudentRefused('Enter a real admission year.');
        }
        try {
            app(IssuanceGuard::class)->assertOpen();
        } catch (IssuanceOnHold $e) {
            throw new StudentRefused($e->getMessage());
        }
        $this->prefix();
    }

    public function next(int $admissionYear): string
    {
        $connection = DB::connection('tenant');
        if ($connection->transactionLevel() === 0) {
            throw new LogicException('Student IDs are issued only inside the transaction that saves the student (D-52).');
        }
        if ($admissionYear < 2000 || $admissionYear > 2999) {
            throw new StudentRefused('Enter a real admission year.');
        }
        try {
            app(IssuanceGuard::class)->assertOpen();
        } catch (IssuanceOnHold $e) {
            throw new StudentRefused($e->getMessage());
        }

        $prefix = $this->prefix();
        $lock = fn () => StudentIdSequence::query()->where('prefix', $prefix)->where('admission_year', $admissionYear)->lockForUpdate()->first();

        $sequence = $lock();
        if ($sequence === null) {
            $connection->table('student_id_sequences')->insertOrIgnore([
                'id' => (string) Str::ulid(), 'prefix' => $prefix, 'admission_year' => $admissionYear, 'next_value' => 1,
                'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $sequence = $lock() ?? throw new LogicException('The Student ID sequence could not be created.');
        }

        $number = $sequence->next_value;
        $width = $this->settings->studentIdWidth();
        if (strlen((string) $number) > $width) {
            throw new StudentRefused("All {$width}-digit Student ID numbers for {$admissionYear} are used. Widen the Student ID number in Student settings, then try again.");
        }

        $sequence->next_value = $number + 1;
        $sequence->save();

        return self::format($prefix, $admissionYear, $number, $width);
    }

    public static function format(string $prefix, int $admissionYear, int $number, int $width): string
    {
        return $prefix.'-'.substr((string) $admissionYear, -2).'-'.str_pad((string) $number, $width, '0', STR_PAD_LEFT);
    }

    public static function isWellFormed(string $value): bool
    {
        return preg_match('/^\d{2}-\d{2}-\d{4}-\d{2}-\d{4,6}$/', $value) === 1;
    }
}
