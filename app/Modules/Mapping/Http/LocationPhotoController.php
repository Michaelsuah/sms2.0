<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Http;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileLifecycle;
use App\Support\Files\FileObject;
use App\Support\Files\FileStore;
use Illuminate\Http\Response;

/**
 * Shows the photo a school attached to a location correction (§8.8.2, MAP-01) to the people who decide it: platform
 * domain, location.verify and the platform.mapping feature (MapAuthority), on every request. The photo is a restricted
 * platform file (stored with the location.verify key, its metadata removed on upload). Every view is audited as a
 * sensitive read. Unknown captures, captures without a photo and inactive files all answer 404.
 */
final class LocationPhotoController
{
    public function __invoke(string $location, MapAuthority $authority, FileStore $files, AuditLogger $audit): Response
    {
        $user = auth('platform')->user();
        abort_unless($user instanceof CentralUser && $authority->allowsPlatform($user, MapAuthority::VERIFY), 403);

        $capture = SchoolLocation::query()->find($location);
        $file = $capture?->photo_file_id === null ? null : FileObject::query()->find($capture->photo_file_id);
        abort_if($capture === null || $file === null || $file->lifecycle_state !== FileLifecycle::Active, 404);

        $audit->recordRead('mapping.location.photo_viewed', $capture, actor: AuditActor::fromUser($user));

        return response($files->contents($file), 200, [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => 'inline; filename="correction-photo.'.$file->extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
