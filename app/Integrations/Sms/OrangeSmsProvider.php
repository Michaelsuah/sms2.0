<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

use Illuminate\Http\Request;

/**
 * The Orange SMS adapter (§12.4: Orange is the launch provider) — GATED BY EV-10. The Orange agreement, its API
 * documentation, sender IDs, credentials and the charging rule for undelivered messages (D-30) do not exist yet, and
 * provider APIs are never invented (governance rule 5). Until they are supplied this adapter delivers nothing: it is
 * not selectable (SmsProviders refuses "orange"), canDeliver() is false, and send() refuses. What the agreement must
 * provide is listed in docs/integrations/orange-sms.md. This class is NOT a completed integration.
 */
final class OrangeSmsProvider implements SmsProvider
{
    public function key(): string
    {
        return 'orange';
    }

    public function canDeliver(): bool
    {
        return false;
    }

    public function send(OutboundSms $message): SmsSendResult
    {
        throw new SmsProviderUnavailable('The Orange SMS adapter is not available until the Orange agreement and credentials are supplied (EV-10).');
    }

    public function verifyWebhook(Request $request): bool
    {
        return false;
    }

    public function parseReports(Request $request): array
    {
        return [];
    }
}
