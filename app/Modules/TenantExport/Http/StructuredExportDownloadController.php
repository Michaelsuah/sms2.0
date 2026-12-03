<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Http;

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\TenantExport\Structured\StructuredExports;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The school downloads its own structured export (§9.10.5). Route group tenant:offboarding, so it also works while the
 * school is suspended or archived; the export is looked up in the resolved school only.
 */
final class StructuredExportDownloadController
{
    public function __invoke(Request $request, string $export, StructuredExports $exports): Response
    {
        $user = $request->user('school');
        abort_unless($user instanceof SchoolUser, 404);

        try {
            [$contents] = $exports->download($user, $export);
        } catch (LifecycleRefused) {
            abort(404);
        }

        return response($contents, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="school-data-export.zip"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
