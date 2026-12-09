<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Onboarding\Models\School\SchoolSetting;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Illuminate\Support\Facades\DB;

/**
 * The width of the NNNN part of NEW Student IDs (§10.2.2 B, D-52; LID-03; ADR 0021 §4 [IMPL-REC]). config.manage
 * under School Configuration. Allowed 4–6 and it only ever grows, so a new number is never printed shorter than one
 * already issued. Issued Student IDs are never reformatted.
 */
final class StudentIdSettings
{
    public function __construct(
        private readonly StudentAuthority $authority,
        private readonly SchoolSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function width(): int
    {
        return $this->settings->studentIdWidth();
    }

    public function widen(?Identity $actor, int $width): void
    {
        $this->authority->require($actor, StudentAuthority::CONFIGURE);
        if ($width < SchoolSettings::STUDENT_ID_WIDTH_DEFAULT || $width > SchoolSettings::STUDENT_ID_WIDTH_MAX) {
            throw StudentRefused::fields(['student_id_width' => 'Choose 4, 5 or 6 digits.']);
        }

        DB::connection('tenant')->transaction(function () use ($width) {
            // Serialises two administrators changing the width at the same moment (grow-only must hold).
            SchoolSetting::query()->where('key', SchoolSettings::STUDENTS)->lockForUpdate()->first();
            $current = $this->settings->studentIdWidth();
            if ($width < $current) {
                throw StudentRefused::fields(['student_id_width' => "Student ID numbers already use {$current} digits. The width can only grow."]);
            }
            if ($width === $current) {
                return;
            }
            $this->settings->put(SchoolSettings::STUDENTS, ['student_id_width' => $width] + $this->settings->get(SchoolSettings::STUDENTS));
            $this->audit->record('students.id_width_changed', AuditSubject::of('school_setting', SchoolSettings::STUDENTS),
                before: ['student_id_width' => $current], after: ['student_id_width' => $width], domain: AuditDomain::School);
        });
    }
}
