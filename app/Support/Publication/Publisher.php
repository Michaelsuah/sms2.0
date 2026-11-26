<?php

declare(strict_types=1);

namespace App\Support\Publication;

use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Writes approved payloads into the publication store (skeleton, §15.10). The approval workflow and the
 * information-class matrix (Table 83) come in Prompt 33; callers pass only data that is already approved.
 * Publishing a subject again replaces its previous publication. Every change is audited.
 */
final class Publisher
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $approvedPayload
     */
    public function publish(string $type, AuditSubject $subject, array $approvedPayload, AuditActor $approver): Publication
    {
        if ($approver->id === null || $subject->id === null) {
            throw new InvalidArgumentException('A publication names its subject and the person who approved it.');
        }

        return DB::connection('central')->transaction(function () use ($type, $subject, $approvedPayload, $approver) {
            $this->withdrawCurrent($type, $subject, $approver, 'Replaced by a newer approved version');

            $publication = new Publication;
            $publication->forceFill([
                'type' => $type,
                'subject_type' => $subject->type,
                'subject_id' => $subject->id,
                'payload' => $approvedPayload,
                'status' => PublicationStatus::Published,
                'approved_by' => $approver->id,
                'approved_at' => Carbon::now('UTC'),
            ])->save();

            $this->audit->record('publication.published', $publication, after: ['type' => $type], actor: $approver);

            return $publication;
        });
    }

    public function unpublish(string $type, AuditSubject $subject, AuditActor $by, string $reason): int
    {
        if (trim($reason) === '' || $by->id === null) {
            throw new InvalidArgumentException('Unpublishing records who did it and why.');
        }

        return DB::connection('central')->transaction(fn () => $this->withdrawCurrent($type, $subject, $by, $reason));
    }

    private function withdrawCurrent(string $type, AuditSubject $subject, AuditActor $by, string $reason): int
    {
        $current = Publication::query()
            ->where('status', PublicationStatus::Published->value)
            ->where('type', $type)
            ->where('subject_type', $subject->type)
            ->where('subject_id', $subject->id)
            ->lockForUpdate()
            ->get();

        foreach ($current as $publication) {
            $publication->forceFill([
                'status' => PublicationStatus::Unpublished,
                'unpublished_by' => $by->id,
                'unpublished_at' => Carbon::now('UTC'),
                'unpublish_reason' => $reason,
            ])->save();

            $this->audit->record('publication.unpublished', $publication, reason: $reason, actor: $by);
        }

        return $current->count();
    }
}
