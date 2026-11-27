<?php

declare(strict_types=1);

namespace App\Support\Files;

use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantKey;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a file through a signed link (route "files.download", middleware "signed").
 *
 * The link only works for the user it was issued to, inside the school it names, before it expires, and only for
 * an Active file. Every download is audited as a sensitive read (§18.5, §17.4). Failures return 404 so the
 * response does not reveal whether a file exists.
 */
final class DownloadFileController
{
    public function __invoke(Request $request, string $scope, string $file, string $user, FileStore $store, CurrentTenant $current, AuditLogger $audit): Response
    {
        $viewer = $request->user();
        abort_if($viewer === null || (string) $viewer->getAuthIdentifier() !== $user, 404);

        if ($scope === StoragePath::CENTRAL) {
            $tenant = null;
            $object = FileObject::query()->find($file);
        } else {
            $tenant = TenantKey::tryFrom($scope);
            abort_unless($tenant !== null && $tenant->equals($current->key()), 404);
            $object = TenantFileObject::query()->find($file);
        }

        abort_if($object === null || $object->lifecycle_state !== FileLifecycle::Active, 404);
        abort_unless($tenant?->value === $store->tenantOf($object)?->value, 404);

        $contents = $store->contents($object);

        $audit->recordRead(
            'file.downloaded',
            $object,
            domain: $tenant === null ? AuditDomain::Platform : AuditDomain::School,
        );

        return response($contents, 200, [
            'Content-Type' => $object->mime_type,
            'Content-Length' => (string) $object->size_bytes,
            'Content-Disposition' => 'attachment; filename="'.$object->id.'.'.$object->extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            // If a browser ever renders the file anyway, it runs without scripts, forms or same-origin access.
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
