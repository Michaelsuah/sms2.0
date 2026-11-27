<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

/** The three grade-sheet families of §10.3.1 / §10.4.4, and the four actions a sponsor or assistant may hold on them. */
enum ReportType: string
{
    case Master = 'master';
    case Periodic = 'periodic';
    case Final = 'final';

    public const ACTIONS = ['view', 'compile', 'print', 'download'];

    /** The school catalog permission for this report type and action, e.g. gradesheet.periodic.compile. */
    public function permission(string $action): string
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new \InvalidArgumentException('Unknown grade-sheet action.');
        }

        return "gradesheet.{$this->value}.{$action}";
    }
}
