<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire\School;

use App\Modules\Notifications\Actions\NotificationSettings;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\Channel;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Notifications\Models\SmsTemplate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Notification settings (§22; NOT-02): channels and wording of each notice, and saved SMS texts. */
#[Layout('platform-admin::layout')]
#[Title('Notification settings')]
final class NotificationSettingsPage extends Component
{
    use SchoolPage;

    public string $type = '';

    /** @var list<string> */
    public array $channels = [];

    public string $channel = '';

    public string $subject = '';

    public string $body = '';

    public ?string $smsTemplateId = null;

    public string $smsName = '';

    public string $smsBody = '';

    public function mount(): void
    {
        $this->type = NotificationTypes::schoolConfigurable()[0] ?? '';
        $this->updatedType();
    }

    protected function featureKey(): string
    {
        return NotificationSettings::FEATURE;
    }

    protected function authorizeComponent(): bool
    {
        return app(NotificationSettings::class)->canConfigure(auth('school')->user());
    }

    // Choosing a notice, a channel or a saved message only reads: property updates (hooks), not actions; every
    // action that writes goes through attempt().
    public function updatedType(): void
    {
        if (! in_array($this->type, NotificationTypes::schoolConfigurable(), true)) {
            $this->type = NotificationTypes::schoolConfigurable()[0] ?? '';
        }
        $type = $this->type;
        $chosen = NotificationPreference::query()->find($type)?->channels;
        $this->channels = is_array($chosen) ? $chosen : array_map(fn (Channel $c) => $c->value, NotificationTypes::defaults($type));
        $first = NotificationTypes::allowed($type)[0] ?? Channel::InApp;
        $this->channel = $first->value;
        $this->updatedChannel();
    }

    public function updatedChannel(): void
    {
        $case = Channel::tryFrom($this->channel);
        $default = $case !== null ? NotificationTypes::template($this->type, $case) : null;
        if ($default === null) {
            $this->channel = '';
            [$this->subject, $this->body] = ['', ''];

            return;
        }
        $channel = $this->channel;
        $row = NotificationTemplate::query()->where('type_key', $this->type)->where('channel', $channel)->first();
        $this->subject = (string) ($row !== null ? $row->subject : $default[0]);
        $this->body = $row !== null ? $row->body : $default[1];
    }

    public function saveChannels(): void
    {
        $this->attempt(fn () => app(NotificationSettings::class)->setChannels($this->user(), $this->type, $this->channels), 'Saved: this notice will be sent the ways you chose.');
    }

    public function saveTemplate(): void
    {
        $this->attempt(fn () => app(NotificationSettings::class)->saveTemplate($this->user(), $this->type, $this->channel, $this->subject === '' ? null : $this->subject, $this->body), 'The wording was saved.');
    }

    public function resetTemplate(): void
    {
        if ($this->attempt(fn () => app(NotificationSettings::class)->resetTemplate($this->user(), $this->type, $this->channel), 'The AfroLandTech wording is back.')) {
            $this->updatedChannel();
        }
    }

    public function updatedSmsTemplateId(): void
    {
        $template = $this->smsTemplateId === null ? null : SmsTemplate::query()->whereKey($this->smsTemplateId)->whereNull('retired_at')->first();
        if ($template === null) {
            $this->reset('smsTemplateId', 'smsName', 'smsBody');

            return;
        }
        [$this->smsName, $this->smsBody] = [$template->name, $template->body];
    }

    public function saveSmsTemplate(): void
    {
        if ($this->attempt(fn () => app(NotificationSettings::class)->saveSmsTemplate($this->user(), $this->smsTemplateId, $this->smsName, $this->smsBody), 'The saved message is ready to use.')) {
            $this->reset('smsTemplateId', 'smsName', 'smsBody');
        }
    }

    public function retireSmsTemplate(string $id): void
    {
        $this->attempt(fn () => app(NotificationSettings::class)->retireSmsTemplate($this->user(), $id), 'The saved message was removed.');
    }

    public function render(): View
    {
        $types = [];
        foreach (NotificationTypes::schoolConfigurable() as $key) {
            $types[$key] = NotificationTypes::name($key);
        }

        return view('notifications::school.settings', [
            'types' => $types,
            'allowed' => $this->type === '' ? [] : NotificationTypes::allowed($this->type),
            'placeholders' => $this->type === '' ? [] : NotificationTypes::placeholders($this->type),
            'smsTemplates' => SmsTemplate::query()->whereNull('retired_at')->orderBy('name')->get(['id', 'name', 'body']),
            'writable' => $this->featureIsWritable(),
            'channelNames' => ['sms' => 'SMS', 'push' => 'Phone or browser alert', 'in_app' => 'Notice in the system', 'email' => 'Email'],
        ]);
    }
}
