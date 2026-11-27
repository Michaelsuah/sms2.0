<?php

declare(strict_types=1);

namespace App\Support\Publication;

/**
 * The only data source for public pages (PUB-05, PUB-08, §15.10 "public pages read only from the publication
 * store"). Read-only: returns currently published items as immutable PublishedItem values. It never exposes the
 * model, the approver, or unpublished rows. Enforced by tests/Arch/PublicControllersTest.php.
 */
final class PublicationReader
{
    public function find(string $type, string $subjectType, string $subjectId): ?PublishedItem
    {
        $row = Publication::query()
            ->where('status', PublicationStatus::Published->value)
            ->where('type', $type)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->latest('approved_at')
            ->first();

        return $row === null ? null : $this->toItem($row);
    }

    /** @return list<PublishedItem> */
    public function list(string $type, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));

        return Publication::query()
            ->where('status', PublicationStatus::Published->value)
            ->where('type', $type)
            ->orderByDesc('approved_at')
            ->limit($limit)
            ->get()
            ->map(fn (Publication $row) => $this->toItem($row))
            ->values()
            ->all();
    }

    private function toItem(Publication $row): PublishedItem
    {
        return new PublishedItem($row->id, $row->type, $row->subject_type, $row->subject_id, $row->payload, $row->approved_at);
    }
}
