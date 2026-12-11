<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Security;

use App\Integrations\Sms\OutboundSms;
use App\Integrations\Sms\SmsProviders;
use App\Integrations\Sms\SmsProviderUnavailable;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\ProviderMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers one security message. The payload (number or address, and the text with its code or link) is encrypted on
 * the queue (ShouldBeEncrypted) and never written anywhere else. Logs the purpose only.
 */
final class SendSecurityMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];

    public int $tries = 4;

    public function __construct(
        public readonly string $channel,
        #[\SensitiveParameter] public readonly string $to,
        #[\SensitiveParameter] public readonly string $text,
        public readonly ?string $subject,
        public readonly string $purpose,
        public readonly ?string $reservationId,
        public readonly int $segments,
    ) {}

    public function handle(SmsProviders $providers, CreditLedger $ledger): void
    {
        if ($this->channel === 'email') {
            $subject = $this->subject ?? 'AfroLandTech SMS security notice';
            Mail::raw($this->text, fn (Message $mail) => $mail->to($this->to)->subject($subject));

            return;
        }

        try {
            $provider = $providers->configured();
            $result = $provider->send(new OutboundSms($this->to, $this->text, 'security:'.$this->purpose.':'.Str::ulid(), true));
        } catch (SmsProviderUnavailable) {
            $this->giveBack($ledger, 'sms_unavailable');

            return;
        }
        if (! $result->accepted) {
            $this->giveBack($ledger, (string) $result->errorCode);

            return;
        }
        (new ProviderMessage)->forceFill(['provider' => $provider->key(), 'provider_message_id' => (string) $result->providerMessageId, 'tenant_id' => null,
            'delivery_id' => (string) Str::ulid(), 'reservation_id' => $this->reservationId, 'segments' => $this->segments, 'status' => ProviderMessage::ACCEPTED])->save();
        if ($this->reservationId !== null) {
            $ledger->settle($this->reservationId, $this->segments, 0);
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->giveBack(app(CreditLedger::class), 'gave_up');
    }

    private function giveBack(CreditLedger $ledger, string $reason): void
    {
        Log::warning('security.message_not_delivered', ['purpose' => $this->purpose, 'reason' => mb_substr($reason, 0, 40)]);
        if ($this->reservationId !== null) {
            $ledger->releaseAll($this->reservationId);
        }
    }
}
