<?php

declare(strict_types=1);

namespace App\Integrations\Push;

use GuzzleHttp\Client;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Web push through the standard Web Push protocol with VAPID (minishlink/web-push). Keys come from the environment
 * (alt.push.*), which reads secrets; nothing is sent when they are missing. The payload is a generic title and a
 * link only (security review M2): the app is opened to read the notice, so no notice content appears on a lock screen,
 * and the payload is end-to-end encrypted (aes128gcm) to the browser. Only allowed push-service hosts are called, with
 * redirects off (PushEndpoints, security review H1).
 */
final class WebPushProvider implements PushProvider
{
    public function configured(): bool
    {
        return (string) config('alt.push.vapid_public_key') !== '' && (string) config('alt.push.vapid_private_key') !== '';
    }

    public function send(PushTarget $target, string $title, ?string $url = null): PushOutcome
    {
        if (! $this->configured()) {
            return PushOutcome::Failed;
        }
        if (! PushEndpoints::allowed($target->endpoint)) {
            return PushOutcome::Expired; // never called; the subscription is revoked
        }
        $push = new WebPush(['VAPID' => [
            'subject' => (string) config('alt.push.vapid_subject'),
            'publicKey' => (string) config('alt.push.vapid_public_key'),
            'privateKey' => (string) config('alt.push.vapid_private_key'),
        ]], ['TTL' => 86400], client: new Client(['allow_redirects' => false, 'timeout' => 10, 'connect_timeout' => 5]));

        $report = $push->sendOneNotification(
            Subscription::create(['endpoint' => $target->endpoint, 'publicKey' => $target->publicKey, 'authToken' => $target->authToken, 'contentEncoding' => 'aes128gcm']),
            (string) json_encode(['title' => $title, 'url' => $url], JSON_THROW_ON_ERROR),
        );

        return match (true) {
            $report->isSuccess() => PushOutcome::Sent,
            $report->isSubscriptionExpired() => PushOutcome::Expired,
            default => PushOutcome::Failed,
        };
    }
}
