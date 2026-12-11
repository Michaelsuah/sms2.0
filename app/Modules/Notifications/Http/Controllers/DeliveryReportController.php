<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Integrations\Sms\SmsProviders;
use App\Modules\Notifications\Engine\DeliveryReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * SMS delivery reports from the provider (§12.3 delivery tracking). Not a page: no session, no CSRF, no tenant in the
 * URL. The provider key in the path must be an available provider (a gated one, such as Orange before EV-10, is 404);
 * the request must carry the provider's signature or it is refused. Nothing in the request chooses the school: that
 * comes from the provider message id recorded when the SMS was sent. Throttled. Never logs numbers or text.
 */
final class DeliveryReportController
{
    public function __invoke(Request $request, string $provider, SmsProviders $providers, DeliveryReports $reports): JsonResponse
    {
        $adapter = $providers->byKey($provider);
        if ($adapter === null || ! $adapter->canDeliver()) { // the fake answers only in development and tests
            abort(404);
        }
        if (! $adapter->verifyWebhook($request)) {
            Log::warning('sms.delivery_report_refused', ['provider' => $adapter->key(), 'reason' => 'signature']);
            abort(403);
        }

        $applied = $reports->receive($adapter, $adapter->parseReports($request));

        return new JsonResponse(['applied' => $applied]);
    }
}
