<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\School;

use App\Modules\Classes\Models\ClassLevel;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Notifications\Actions\SmsDraft;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Engine\NotificationRefused;
use App\Modules\Notifications\Engine\Preview;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\Notifications\Models\SmsTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Send SMS (§12.3; COM-04, COM-05, SMS-02, D-31): compose, see the recipients, segments and cost before sending, send
 * now or at a set time, and follow your own messages (status per recipient; failed ones stay visible with the reason,
 * "failed SMS handling"). Numbers are shown masked. Authorization: SmsSending on every request and every action.
 */
#[Layout('platform-admin::layout')]
#[Title('Send SMS')]
final class SendSmsPage extends Component
{
    use SchoolPage;

    public string $audience = 'individual';

    public string $phone = '';

    public string $label = '';

    public string $target = '';

    public string $message = '';

    public bool $emergency = false;

    public bool $schedule = false;

    public string $scheduledFor = '';

    public string $template = '';

    public string $cancelReason = '';

    public ?string $opened = null;

    /** One key per compose: a double click or a retried request sends once. */
    #[Locked]
    public string $composeKey = '';

    public function mount(): void
    {
        $this->composeKey = (string) Str::ulid();
        $audiences = app(SmsSending::class)->audiences($this->user());
        $this->audience = $audiences[0] ?? 'individual';
    }

    protected function featureKey(): string
    {
        return 'sms';
    }

    protected function authorizeComponent(): bool
    {
        return app(SmsSending::class)->canCompose(auth('school')->user());
    }

    public function updatedAudience(): void
    {
        $this->target = '';
    }

    // Choosing a saved message or opening a message's recipients only reads: property updates, not actions; every
    // action that writes goes through attempt().
    public function updatedTemplate(): void
    {
        $body = SmsTemplate::query()->whereKey($this->template)->whereNull('retired_at')->value('body');
        if (is_string($body)) {
            $this->message = $body;
        }
    }

    public function send(): void
    {
        $sent = $this->attempt(function () {
            $outcome = app(SmsSending::class)->send($this->user(), $this->draft());
            $this->notice = $outcome->scheduled
                ? "Scheduled for {$outcome->recipients} recipient(s). {$outcome->smsCost} credits are set aside until it is sent; cancel it below to release them."
                : "Queued for {$outcome->recipients} recipient(s) using {$outcome->smsCost} credits.".($outcome->skipped > 0 ? " {$outcome->skipped} had no phone number and were skipped." : '');
        }, 'Your message is on its way.');
        if ($sent) {
            $this->reset('message', 'phone', 'label', 'emergency', 'schedule', 'scheduledFor', 'template');
        }
        // A new key after every attempt: a refused send recorded nothing to send, so trying again (after a top-up, or
        // with fewer people) is a new message, never "already sent". A double click inside one request still sends once.
        $this->composeKey = (string) Str::ulid();
    }

    public function cancel(string $messageId): void
    {
        $this->attempt(fn () => app(SmsSending::class)->cancel($this->user(), $messageId, $this->cancelReason), 'The scheduled message was cancelled and its credits released.');
        $this->cancelReason = '';
    }

    public function render(): View
    {
        $sending = app(SmsSending::class);
        $user = $this->user();
        $preview = null;
        $previewError = null;
        if (trim($this->message) !== '' && ($this->audience !== 'individual' || trim($this->phone) !== '') && (! $this->needsTarget() || $this->target !== '')) {
            try {
                $preview = $sending->preview($user, $this->draft());
            } catch (AuthorizationException|NotificationRefused|\InvalidArgumentException $e) {
                $previewError = $e->getMessage();
            }
        }
        $scope = $sending->classScope($user);
        $sections = ClassSection::query()->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
        $mine = SmsMessage::query()->where('sender_id', $user->id)->orderByDesc('created_at')->limit(15)->get();
        $opened = $this->opened !== null ? $mine->firstWhere('id', $this->opened) : null;

        return view('notifications::school.send', [
            'audiences' => array_intersect_key(self::AUDIENCE_LABELS, array_flip($sending->audiences($user))),
            'sections' => $sections,
            'levels' => ClassLevel::query()->whereNull('retired_at')->orderBy('position')->pluck('name', 'id')->all(),
            'templates' => SmsTemplate::query()->whereNull('retired_at')->orderBy('name')->pluck('name', 'id')->all(),
            'canEmergency' => $sending->canSendEmergency($user),
            'preview' => $preview,
            'previewError' => $previewError,
            'mine' => $mine,
            'counts' => $this->counts($mine->pluck('id')->all()),
            'openedRecipients' => $opened === null ? collect() : Delivery::query()->where('sms_message_id', $opened->id)->orderBy('recipient_label')->limit(500)
                ->get(['id', 'recipient_label', 'address_hint', 'status', 'failure_class', 'failure_reason', 'segments', 'sent_at', 'delivered_at', 'failed_at']),
            'writable' => $this->featureIsWritable(),
        ]);
    }

    public const AUDIENCE_LABELS = [
        'individual' => 'One phone number', 'class' => 'Parents of a class', 'level' => 'Parents of a grade or level',
        'parents' => 'All parents and guardians', 'teachers' => 'All teachers', 'staff' => 'All staff', 'school' => 'The whole school (parents and staff)',
    ];

    public static function shortfallText(Preview $p, bool $emergency): ?string
    {
        $short = $p->shortfall($emergency);

        return $short > 0 ? "This needs {$p->cost} credits but only ".max(0, $p->available).($emergency ? ' plus '.(int) $p->emergencyRemaining.' emergency' : '')." are available: short by {$short}. Send to fewer people, shorten the message, or ask AfroLandTech for a top-up." : null;
    }

    private function needsTarget(): bool
    {
        return in_array($this->audience, ['class', 'level'], true);
    }

    private function draft(): SmsDraft
    {
        $when = null;
        if ($this->schedule) {
            $when = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $this->scheduledFor) === 1
                ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->scheduledFor, 'Africa/Monrovia')?->utc() : null;
            if ($when === null) {
                throw new NotificationRefused('Choose the date and time to send.');
            }
        }

        return new SmsDraft($this->audience, $this->message, $this->composeKey, $this->audience === 'individual' ? trim($this->phone) : null,
            $this->label !== '' ? mb_substr(trim($this->label), 0, 80) : null, $this->needsTarget() ? $this->target : null, $this->emergency, $when);
    }

    /** @param list<string> $ids @return array<string, array<string, int>> */
    private function counts(array $ids): array
    {
        $counts = [];
        foreach (Delivery::query()->whereIn('sms_message_id', $ids)->selectRaw('sms_message_id, status, COUNT(*) as n')->groupBy('sms_message_id', 'status')->get() as $row) {
            $counts[(string) $row->getAttribute('sms_message_id')][(string) $row->getAttribute('status')] = (int) $row->getAttribute('n');
        }

        return $counts;
    }
}
