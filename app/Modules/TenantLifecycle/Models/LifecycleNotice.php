<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * One notice to a school's administrators and Principal (D-24 stage notices, D-46 manual export notices; §9.10.7
 * "deletion warning log ... sent, and to whom"). Shown in-app on the school's offboarding page as soon as it is
 * recorded. SMS and email go through the Notification Engine (Prompt 18, EngineLifecycleNotifier), which tracks each
 * delivery itself (§12.3): external_delivery = pending_engine means "handed to the engine"; suppressed means never sent.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $stage
 * @property list<string> $audience
 * @property bool $export_offered
 * @property array<string, mixed>|null $details
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string $external_delivery pending_engine | suppressed
 * @property string|null $suppressed_reason
 * @property CarbonImmutable $due_by
 * @property CarbonImmutable $recorded_at
 */
final class LifecycleNotice extends CentralModel
{
    public const AUDIENCE = ['school_administrator', 'principal'];

    protected $table = 'tenant_lifecycle_notices';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'audience' => 'array', 'export_offered' => 'boolean', 'details' => 'array',
            'due_by' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime',
        ];
    }

    /** Plain-language title for the school (§30.3). */
    public function title(): string
    {
        return match ($this->stage) {
            'cancellation_requested' => 'Cancellation requested',
            'cancellation_withdrawn' => 'Cancellation withdrawn',
            'cancelled' => 'Your school\'s access is suspended (cancelled)',
            'archived' => 'Your school\'s data has moved to the retention archive',
            'final_warning' => 'Final warning: permanent deletion is scheduled',
            'reactivated' => 'Your school has been reactivated',
            'suspended' => 'Your school\'s access is suspended',
            'pending_deletion' => 'Permanent deletion is awaiting approval',
            'deleted' => 'Your school\'s data has been deleted',
            'manual_export' => 'AfroLandTech exported your school\'s database',
            default => 'Notice from AfroLandTech',
        };
    }
}
