<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\Channel;
use App\Modules\Notifications\Engine\NotificationRefused;
use App\Modules\Notifications\Engine\Templates;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Notifications\Models\SmsTemplate;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * What a school may configure about its notices (§22 "SMS templates configurable", "notification channel
 * preference"; NOT-02): the channels of each configurable type, within what AfroLandTech allows; the wording per
 * channel, with only the type's placeholders; saved SMS texts. Needs notifications.configure and School Configuration
 * writable. Every change is audited.
 */
final class NotificationSettings
{
    public const FEATURE = 'school_configuration';

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
        private readonly Templates $templates,
        private readonly AuditLogger $audit,
    ) {}

    public function canConfigure(?Identity $user, string $action = 'view'): bool
    {
        return $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School && $user->user_type === 'staff' && ! $user->isSuspended()
            && $this->context->tenantId() !== null && $user->schoolTenantId() === $this->context->tenantId()
            && $this->features->allows(self::FEATURE, $action) && $this->permissions->has($user, 'notifications.configure');
    }

    /** @param list<string> $channels */
    public function setChannels(?Identity $user, string $type, array $channels): void
    {
        $user = $this->require($user);
        $this->configurable($type);
        $allowed = array_map(fn (Channel $c) => $c->value, NotificationTypes::allowed($type));
        $chosen = array_values(array_intersect($allowed, $channels));
        if ($chosen === []) {
            throw new NotificationRefused('Choose at least one way to send this notice.');
        }
        $before = NotificationPreference::query()->find($type)?->channels;
        $preference = NotificationPreference::query()->find($type) ?? (new NotificationPreference)->forceFill(['type_key' => $type]);
        $preference->forceFill(['channels' => $chosen, 'updated_by' => $user->id])->save();
        $this->audit->record('notifications.channels_set', null, before: ['type' => $type, 'channels' => $before], after: ['type' => $type, 'channels' => $chosen], domain: AuditDomain::School);
    }

    public function saveTemplate(?Identity $user, string $type, string $channel, ?string $subject, string $body): void
    {
        $user = $this->require($user);
        $this->configurable($type);
        $channelCase = Channel::tryFrom($channel);
        if ($channelCase === null || NotificationTypes::template($type, $channelCase) === null) {
            throw new NotificationRefused('This notice has no wording for that channel.');
        }
        $body = trim($body);
        $subject = $subject === null ? null : trim($subject);
        if ($body === '' || mb_strlen($body) > 2000 || ($subject !== null && mb_strlen($subject) > 191)) {
            throw new NotificationRefused('Write the message (up to 2,000 characters; a title up to 191).');
        }
        $unknown = $this->templates->unknownPlaceholders($type, ($subject ?? '').' '.$body);
        if ($unknown !== []) {
            throw new NotificationRefused('These names in braces are not available for this notice: {'.implode('}, {', $unknown).'}. Use only: {'.implode('}, {', NotificationTypes::placeholders($type)).'}.');
        }
        $row = NotificationTemplate::query()->where('type_key', $type)->where('channel', $channel)->first() ?? (new NotificationTemplate)->forceFill(['type_key' => $type, 'channel' => $channel]);
        $before = $row->exists ? ['subject' => $row->subject, 'body' => $row->body] : [];
        $row->forceFill(['subject' => $channel === 'sms' ? null : $subject, 'body' => $body, 'is_default' => false, 'updated_by' => $user->id])->save();
        $this->templates->forget();
        $this->audit->record('notifications.template_saved', $row, before: $before, after: ['type' => $type, 'channel' => $channel, 'subject' => $row->subject, 'body' => $body], domain: AuditDomain::School);
    }

    /** Back to the AfroLandTech wording (§22: defaults remain available). */
    public function resetTemplate(?Identity $user, string $type, string $channel): void
    {
        $this->require($user);
        $this->configurable($type);
        $default = ($c = Channel::tryFrom($channel)) !== null ? NotificationTypes::template($type, $c) : null;
        if ($default === null) {
            throw new NotificationRefused('This notice has no wording for that channel.');
        }
        $this->saveTemplate($user, $type, $channel, $default[0], $default[1]);
        NotificationTemplate::query()->where('type_key', $type)->where('channel', $channel)->update(['is_default' => true]);
    }

    public function saveSmsTemplate(?Identity $user, ?string $id, string $name, string $body): SmsTemplate
    {
        $user = $this->require($user);
        $name = trim($name);
        $body = trim($body);
        if ($name === '' || mb_strlen($name) > 80 || $body === '' || mb_strlen($body) > SmsDraft::MAX_CHARACTERS) {
            throw new NotificationRefused('Give the saved message a name (up to 80 characters) and a text (up to '.SmsDraft::MAX_CHARACTERS.').');
        }
        $template = $id === null ? new SmsTemplate : (SmsTemplate::query()->whereKey($id)->whereNull('retired_at')->first() ?? throw new NotificationRefused('This saved message was not found.'));
        $template->forceFill($id === null ? ['name' => $name, 'body' => $body, 'created_by' => $user->id] : ['name' => $name, 'body' => $body, 'updated_by' => $user->id]);
        try {
            $template->save();
        } catch (UniqueConstraintViolationException) {
            throw new NotificationRefused('A saved message with this name exists already.');
        }
        $this->audit->record('notifications.sms_template_saved', $template, after: ['name' => $name], domain: AuditDomain::School);

        return $template;
    }

    public function retireSmsTemplate(?Identity $user, string $id): void
    {
        $user = $this->require($user);
        $template = SmsTemplate::query()->whereKey($id)->whereNull('retired_at')->first() ?? throw new NotificationRefused('This saved message was not found.');
        $template->forceFill(['retired_at' => CarbonImmutable::now(), 'updated_by' => $user->id])->save();
        $this->audit->record('notifications.sms_template_retired', $template, after: ['name' => $template->name], domain: AuditDomain::School);
    }

    private function require(?Identity $user): SchoolUser
    {
        if (! $user instanceof SchoolUser || ! $this->canConfigure($user, 'write')) {
            throw new AuthorizationException('You are not permitted to change notification settings.');
        }

        return $user;
    }

    private function configurable(string $type): void
    {
        if (! in_array($type, NotificationTypes::schoolConfigurable(), true)) {
            throw new NotificationRefused('This notice cannot be changed by the school.');
        }
    }
}
