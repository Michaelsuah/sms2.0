<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Http;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\TenantExport\ExportDownloads;
use App\Modules\TenantExport\Models\ExportDownload;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a staged, ENCRYPTED tenant export bundle once (§19.1, D13-1). Platform domain, MFA and tenant.export are
 * enforced by the route; ExportDownloads re-checks the user, the token, the expiry and the checksum, and marks the
 * link used before a byte is sent. The staged copy is deleted after sending. Any refusal is a plain 404.
 */
final class ExportDownloadController
{
    public function __invoke(Request $request, string $download, string $token, ExportDownloads $downloads): Response
    {
        $user = $request->user('platform');
        abort_unless($user instanceof CentralUser, 404);

        try {
            $path = $downloads->consume($user, $download, $token, $request->ip() === null ? null : hash_hmac('sha256', $request->ip(), (string) config('app.key')));
        } catch (LifecycleRefused) {
            abort(404);
        }

        $record = ExportDownload::query()->findOrFail($download);

        return response()->download($path, 'tenant-export-'.$record->export_job_id.'.tar', [
            'Content-Type' => 'application/x-tar',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend();
    }
}
