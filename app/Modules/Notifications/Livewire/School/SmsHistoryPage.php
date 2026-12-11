<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\School;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\SmsMessage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The school's SMS history and reporting (§12.3 "history", "usage tracking", "reporting of volume, cost and delivery
 * rate by module and date"; sms.history_view). Every message with per-recipient status; failed recipients stay
 * visible with the reason. Numbers are masked; message text is shown only to holders of this permission.
 */
#[Layout('platform-admin::layout')]
#[Title('SMS history')]
final class SmsHistoryPage extends Component
{
    use SchoolPage;
    use WithPagination;

    public string $from = '';

    public string $to = '';

    public string $module = '';

    public string $status = '';

    public ?string $opened = null;

    public function mount(): void
    {
        $this->from = CarbonImmutable::now('Africa/Monrovia')->subDays(30)->toDateString();
        $this->to = CarbonImmutable::now('Africa/Monrovia')->toDateString();
    }

    protected function featureKey(): string
    {
        return 'sms';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return app(SmsSending::class)->isSchoolStaff($user) && app(Permissions::class)->has($user, 'sms.history_view');
    }

    public function updating(string $name): void
    {
        if ($name !== 'opened') {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        [$from, $to] = $this->range();
        $base = fn () => SmsMessage::query()->where('created_at', '>=', $from)->where('created_at', '<=', $to)
            ->when($this->module !== '', fn ($q) => $q->where('source_module', $this->module))
            ->when(in_array($this->status, ['scheduled', 'queued', 'completed', 'cancelled'], true), fn ($q) => $q->where('status', $this->status));
        $messages = $base()->orderByDesc('created_at')->paginate(25);
        $senders = SchoolUser::query()->whereIn('id', $messages->getCollection()->pluck('sender_id')->filter()->unique()->all())->pluck('name', 'id');

        // Reporting: volume, credits charged and delivery rate by module (D-30: post-acceptance failures are charged).
        $charged = "SUM(CASE WHEN d.status IN ('sent','delivered') OR d.failure_class = 'post_acceptance' THEN d.segments ELSE 0 END)";
        $report = DB::connection('tenant')->table('sms_messages as m')->join('notification_deliveries as d', 'd.sms_message_id', '=', 'm.id')
            ->where('m.created_at', '>=', $from)->where('m.created_at', '<=', $to)
            ->when($this->module !== '', fn ($q) => $q->where('m.source_module', $this->module))
            ->selectRaw("m.source_module as module, COUNT(DISTINCT m.id) as messages, COUNT(d.id) as recipients, {$charged} as credits,
                SUM(CASE WHEN d.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN d.status IN ('sent','delivered') OR d.failure_class = 'post_acceptance' THEN 1 ELSE 0 END) as accepted,
                SUM(CASE WHEN d.status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->groupBy('m.source_module')->orderBy('m.source_module')->get();
        $daily = DB::connection('tenant')->table('sms_messages as m')->join('notification_deliveries as d', 'd.sms_message_id', '=', 'm.id')
            ->where('m.created_at', '>=', $from)->where('m.created_at', '<=', $to)
            ->when($this->module !== '', fn ($q) => $q->where('m.source_module', $this->module))
            ->selectRaw("DATE(m.created_at) as day, COUNT(DISTINCT m.id) as messages, {$charged} as credits")->groupByRaw('DATE(m.created_at)')->orderBy('day')->get();

        return view('notifications::school.history', [
            'messages' => $messages,
            'senders' => $senders,
            'modules' => SmsMessage::query()->distinct()->orderBy('source_module')->pluck('source_module', 'source_module')->all(),
            'report' => $report,
            'daily' => $daily,
            'recipients' => $this->opened === null ? collect() : Delivery::query()->where('sms_message_id', $this->opened)->orderBy('recipient_label')->limit(1000)
                ->get(['id', 'recipient_label', 'address_hint', 'status', 'failure_class', 'failure_reason', 'segments']),
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} in UTC */
    private function range(): array
    {
        $tz = 'Africa/Monrovia';
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) === 1 ? CarbonImmutable::createFromFormat('Y-m-d', $this->from, $tz) : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) === 1 ? CarbonImmutable::createFromFormat('Y-m-d', $this->to, $tz) : null;
        $from ??= CarbonImmutable::now($tz)->subDays(30);
        $to ??= CarbonImmutable::now($tz);

        return [$from->startOfDay()->utc(), $to->endOfDay()->utc()];
    }
}
