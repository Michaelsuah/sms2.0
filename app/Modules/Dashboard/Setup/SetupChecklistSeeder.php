<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Setup;

/** Provisioning hook (alt.tenancy.seeders, Prompt 05): every new school gets its guided-setup steps (§30.3). */
final class SetupChecklistSeeder
{
    public function __construct(private readonly SetupChecklist $checklist) {}

    public function run(): void
    {
        $this->checklist->seed();
    }
}
