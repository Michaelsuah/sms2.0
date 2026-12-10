<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Models;

use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * One individually granted Assistant Sponsor action for one report type (§10.3.1: "view, compile, print, and download,
 * separately for Master Grade Sheets, Periodic Grade Sheets/Report Cards, and Final Yearly Grade Sheets/Report
 * Cards"). Defaults are none. Revoking keeps the row (history, "assignment and permission history is kept and audited").
 *
 * @property string $id
 * @property string $class_sponsor_assignment_id
 * @property string $report_type
 * @property string $action
 * @property CarbonImmutable $granted_at
 * @property CarbonImmutable|null $revoked_at
 */
final class AssistantSponsorGrant extends TenantModel
{
    protected $table = 'assistant_sponsor_grants';

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        // Access follows the active assignment at once, even later in the same request (ScopeEvaluator memo).
        self::saved(fn () => ScopeEvaluator::forgetResolved());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['granted_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
