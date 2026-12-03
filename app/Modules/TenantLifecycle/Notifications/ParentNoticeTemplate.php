<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Notifications;

use App\Modules\Tenancy\Models\Tenant;

/**
 * D-24: informing parents is the school's responsibility; AfroLandTech provides a ready-made notice the school can
 * copy, edit and send. Only dates and the school's own name and code are filled in. It states no legal position
 * (the legal duty to inform parents is still to be confirmed, §26.2 / EV-01).
 */
final class ParentNoticeTemplate
{
    public function render(Tenant $tenant, string $schoolName): string
    {
        $template = (string) file_get_contents(base_path((string) config('alt.lifecycle.parent_notice_template')));
        $date = fn ($d) => $d?->setTimezone('Africa/Monrovia')->format('j F Y') ?? '[date]';

        return strtr($template, [
            '{school_name}' => $schoolName,
            '{school_code}' => (string) $tenant->school_code,
            '{cancelled_on}' => $date($tenant->cancelled_at),
            '{deletion_on}' => $date($tenant->scheduled_deletion_at),
            '{school_contact}' => '[school phone and email]',
        ]);
    }
}
