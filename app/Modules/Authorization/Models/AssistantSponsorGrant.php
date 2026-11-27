<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models;

use App\Support\Database\TenantModel;

/**
 * One individually granted Assistant Sponsor action for one report type (§10.3.1: "view, compile, print, and download,
 * separately for Master Grade Sheets, Periodic Grade Sheets/Report Cards, and Final Yearly Grade Sheets/Report
 * Cards"). Revoking keeps the row (history, §10.3.1 "assignment and permission history is kept and audited").
 *
 * @property string $assignment_id
 * @property string $report_type
 * @property string $action
 */
final class AssistantSponsorGrant extends TenantModel
{
    protected $table = 'assistant_sponsor_grants';

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['granted_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
