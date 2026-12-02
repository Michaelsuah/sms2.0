<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileLifecycle;
use App\Support\Files\FileObject;
use App\Support\Files\FileStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves an onboarding photo (§8.5 "stored in platform file storage with restricted access"). Platform domain only,
 * onboarding.contacts_view, and every view is audited as a sensitive read. Unknown or missing photos answer 404.
 */
final class PhotoController
{
    public function __invoke(Request $request, string $reference, string $kind, OnboardingAuthority $authority, FileStore $files, AuditLogger $audit): Response
    {
        $user = auth('platform')->user();
        abort_unless($user instanceof CentralUser && $authority->allows($user, OnboardingAuthority::CONTACTS), 403);
        abort_unless(in_array($kind, ['principal', 'school'], true), 404);

        $record = OnboardingRecord::query()->where('reference', $reference)->first();
        $file = $record === null ? null : FileObject::query()->find((string) $record->{$kind.'_photo_file_id'});
        abort_if($file === null || $file->lifecycle_state !== FileLifecycle::Active || $file->owner_id !== $record->id, 404);

        $audit->recordRead('onboarding.photo_viewed', $record, reason: $kind, actor: AuditActor::fromUser($user));

        return response($files->contents($file), 200, [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => 'inline; filename="'.$kind.'.'.$file->extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
