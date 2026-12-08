<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Provisioning;

use App\Modules\Dashboard\Models\SetupChecklistItem;

/**
 * The provisioning hook for the default academic-structure configuration (TEN-09, §9.9; Prompt 12 hook
 * alt.onboarding.academic_structure_hook; P12-F4). Runs inside the new school's database.
 *
 * Q-027 safe default, kept (ADR 0020 §8): §9.11.1 forbids a hardcoded hierarchy, and the school's levels and dates are
 * the school's to choose, so the default configuration is EMPTY: no year, no level, no structure is invented. The
 * school is sent to the builder by its setup checklist ("Academic year and structure"), whose step stays open until
 * a structure with levels and parts is saved. The academic-calendar tables exist from the tenant migrations.
 *
 * @return array<string, mixed> step detail recorded on the provisioning run
 */
final class AcademicStructureHook
{
    /** @return array<string, mixed> */
    public function run(): array
    {
        $step = SetupChecklistItem::query()->where('key', 'academic_structure')->value('status');

        return [
            'default_configuration' => 'empty (Q-027): no year, level or structure is created for the school',
            'instruction' => 'The school sets its academic levels, year and structure from its setup checklist (Academic year and structure).',
            'checklist_step' => is_string($step) ? $step : 'created with the checklist step',
        ];
    }
}
