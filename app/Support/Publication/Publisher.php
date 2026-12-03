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
            // D-22 (code review C13-4): while the subject's public presence is suspended (a cancelled school), a newly
            // approved version stays suspended too and replaces the suspended one of its type, so reactivation
            // restores exactly one current version per type and nothing becomes public early.
            $suspended = Publication::query()->where('status', PublicationStatus::Suspended->value)
                ->where('subject_type', $subject->type)->where('subject_id', $subject->id)->lockForUpdate()->exists();
            $this->withdrawCurrent($type, $subject, $approver, 'Replaced by a newer approved version');
            if ($suspended) {
                $this->withdrawCurrent($type, $subject, $approver, 'Replaced by a newer approved version', PublicationStatus::Suspended);
            }

            $publication = new Publication;
            $publication->forceFill([
                'type' => $type,
                'subject_type' => $subject->type,
                'subject_id' => $subject->id,
                'payload' => $approvedPayload,
                'status' => $suspended ? PublicationStatus::Suspended : PublicationStatus::Published,
                'approved_by' => $approver->id,
                'approved_at' => Carbon::now('UTC'),
            ])->save();

            $this->audit->record($suspended ? 'publication.published_suspended' : 'publication.published', $publication, after: ['type' => $type], actor: $approver);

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

    /**
     * D-22 (Prompt 13): withdraws every current publication of a subject (all types) from public view, keeping each
     * approved payload so reactivation can restore it unchanged. Runs inside the caller's transaction.
     */
    public function suspendSubject(string $subjectType, string $subjectId, AuditActor $by, string $reason): int
    {
        return $this->switchSubject($subjectType, $subjectId, PublicationStatus::Published, PublicationStatus::Suspended, $by, $reason, 'publication.suspended');
    }

    /** D-22 / D-23: puts the suspended publications of a subject back exactly as they were approved. */
    public function restoreSubject(string $subjectType, string $subjectId, AuditActor $by, string $reason): int
    {
        return $this->switchSubject($subjectType, $subjectId, PublicationStatus::Suspended, PublicationStatus::Published, $by, $reason, 'publication.restored');
    }

    private function switchSubject(string $subjectType, string $subjectId, PublicationStatus $from, PublicationStatus $to, AuditActor $by, string $reason, string $action): int
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A change of public visibility records why.');
        }

        return DB::connection('central')->transaction(function () use ($subjectType, $subjectId, $from, $to, $by, $reason, $action) {
            $rows = Publication::query()->where('status', $from->value)->where('subject_type', $subjectType)->where('subject_id', $subjectId)->lockForUpdate()->get();

            foreach ($rows as $publication) {
                $publication->forceFill(['status' => $to])->save();
                $this->audit->record($action, $publication, before: ['status' => $from->value], after: ['status' => $to->value], reason: $reason, actor: $by);
            }

            return $rows->count();
        });
    }

    private function withdrawCurrent(string $type, AuditSubject $subject, AuditActor $by, string $reason, PublicationStatus $status = PublicationStatus::Published): int
    {
        $current = Publication::query()
            ->where('status', $status->value)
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
