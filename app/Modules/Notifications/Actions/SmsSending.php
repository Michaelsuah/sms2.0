<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Authorization\Scope\ActiveAssignment;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\Channel;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRefused;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Engine\Preview;
use App\Modules\Notifications\Engine\Priority;
use App\Modules\Notifications\Engine\SendOutcome;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\Notifications\Recipients\SchoolDirectory;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Models\Billing;
use App\Modules\Tenancy\Support\TenantContext;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sending SMS from a school (§12.3, §12.5, D-31; SMS-02, COM-04, COM-05). Every action is authorized here on the
 * server: a staff account of the resolved school, the "sms" feature (write), sms.send, plus sms.send_bulk for a level,
 * all parents, staff, teachers or the whole school (§12.5 "bulk and school-wide sending needs specific permissions"), and
 * for a class the assignment scope (school-wide scope or an active assignment in that class, §10.3.1). An Emergency SMS
 * also needs sms.emergency and the "sms.emergency" feature (D-31). Sends are rate-limited per school.
 */
final class SmsSending
{
    public function __construct(
        private readonly NotificationEngine $engine,
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly ScopeEvaluator $scope,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly SchoolDirectory $directory,
    ) {}

    /** Whether the user may open the send screen at all. */
    public function canCompose(?Identity $user): bool
    {
        return $this->isSchoolStaff($user) && $this->features->allows('sms', 'view') && $this->permissions->has($user, 'sms.send');
    }

    public function canSendEmergency(?Identity $user): bool
    {
        return $this->isSchoolStaff($user) && $this->permissions->has($user, 'sms.emergency') && $this->features->allows('sms.emergency', 'write');
    }

    /** @return list<string> the audiences this user may choose */
    public function audiences(SchoolUser $user): array
    {
        if (! $this->permissions->has($user, 'sms.send')) {
            return [];
        }

        return array_values(array_filter(SmsDraft::AUDIENCES, fn (string $a) => ! in_array($a, SmsDraft::BULK, true) || $this->permissions->has($user, 'sms.send_bulk')));
    }

    /** @return list<string>|null class section ids the user may message, or null for every class */
    public function classScope(SchoolUser $user): ?array
    {
        if ($this->permissions->has($user, 'academic.school_wide_scope')) {
            return null;
        }

        return array_values(array_unique(array_map(fn (ActiveAssignment $a) => $a->classRef, $this->scope->activeAssignments($user))));
    }

    public function preview(?Identity $user, SmsDraft $draft): Preview
    {
        $user = $this->authorize($user, $draft, write: false);

        return $this->engine->preview($this->request($user, $draft));
    }

    /**
     * @throws AuthorizationException
     * @throws InsufficientCredits
     * @throws NotificationRefused
     */
    public function send(?Identity $user, SmsDraft $draft): SendOutcome
    {
        $user = $this->authorize($user, $draft, write: true);
        $key = 'sms-send:'.$this->context->tenantId();
        $limit = max(1, (int) config('alt.sms.sends_per_minute', 20));
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw new NotificationRefused('Too many messages were sent from your school in the last minute. Wait a minute and try again.');
        }
        RateLimiter::hit($key, 60);

        $outcome = $this->engine->send($this->request($user, $draft));
        $this->audit->record($draft->emergency ? 'sms.emergency_sent' : ($draft->scheduledFor !== null ? 'sms.scheduled' : 'sms.sent'), null,
            after: ['message' => $outcome->smsMessageId, 'audience' => $draft->audience, 'recipients' => $outcome->recipients, 'credits' => $outcome->smsCost,
                'skipped' => $outcome->skipped, 'scheduled_for' => $draft->scheduledFor?->toIso8601String()], domain: AuditDomain::School);

        return $outcome;
    }

    /** Cancels a scheduled send before its time (D18-5). The sender, or someone with the whole school's history. */
    public function cancel(?Identity $user, string $smsMessageId, string $reason): void
    {
        if (! $this->isSchoolStaff($user) || ! $this->features->allows('sms', 'write') || ! $this->permissions->has($user, 'sms.send')) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
        $message = SmsMessage::query()->find($smsMessageId) ?? throw new NotificationRefused('This message was not found.');
        $own = $message->sender_id !== null && hash_equals($message->sender_id, $user->identityId());
        if (! $own && ! ($this->permissions->has($user, 'sms.history_view') && $this->permissions->has($user, 'sms.send_bulk'))) {
            throw new AuthorizationException('Only the sender or a school SMS administrator can cancel this message.');
        }
        if (mb_strlen(trim($reason)) < 3) {
            throw new NotificationRefused('Give a short reason for cancelling.');
        }
        $this->engine->cancelScheduled((string) $message->request_id, $user->identityId(), trim($reason));
        $this->audit->record('sms.schedule_cancelled', null, after: ['message' => $message->id, 'credits_released' => $message->cost_credits], reason: trim($reason), domain: AuditDomain::School);
    }

    /** Whether this user may see this message in the history (own messages, or everything with sms.history_view). */
    public function canSee(?Identity $user, SmsMessage $message): bool
    {
        if (! $this->isSchoolStaff($user) || ! $this->features->allows('sms', 'view')) {
            return false;
        }

        return $this->permissions->has($user, 'sms.history_view')
            || ($message->sender_id !== null && hash_equals($message->sender_id, $user->identityId()));
    }

    /** @phpstan-assert-if-true SchoolUser $user */
    public function isSchoolStaff(?Identity $user): bool
    {
        return $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School && $user->user_type === 'staff' && ! $user->isSuspended()
            && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId();
    }

    private function authorize(?Identity $user, SmsDraft $draft, bool $write): SchoolUser
    {
        if (! $this->isSchoolStaff($user) || ! $this->features->allows('sms', $write ? 'write' : 'view')) {
            throw new AuthorizationException('SMS is not available to you in this school.');
        }
        if (! $this->permissions->has($user, 'sms.send') || ($draft->isBulk() && ! $this->permissions->has($user, 'sms.send_bulk'))) {
            throw new AuthorizationException($draft->isBulk() ? 'You are not permitted to send SMS to a whole group or the school.' : 'You are not permitted to send SMS.');
        }
        if ($draft->audience === 'class') {
            $scope = $this->classScope($user);
            if ($draft->targetId === null || ($scope !== null && ! in_array($draft->targetId, $scope, true))) {
                throw new AuthorizationException('You can only message the parents of classes you are assigned to.');
            }
        }
        // One guardian: within the sender's class scope too (security review H2), unless the role is school-wide.
        if ($draft->audience === 'guardian') {
            $scope = $this->classScope($user);
            if ($draft->targetId === null || ($scope !== null && ! $this->directory->guardianInSections($draft->targetId, $scope))) {
                throw new AuthorizationException('You can only message the parents of classes you are assigned to.');
            }
        }
        if ($draft->emergency && ! $this->canSendEmergency($user)) {
            throw new AuthorizationException('Only people with the Emergency SMS permission can send an Emergency SMS.');
        }
        if ($draft->emergency && $draft->scheduledFor !== null) {
            throw new NotificationRefused('An Emergency SMS is sent at once; it cannot be scheduled.');
        }
        if ($draft->scheduledFor !== null && $draft->scheduledFor->lessThanOrEqualTo(CarbonImmutable::now()->addMinute())) {
            throw new NotificationRefused('Choose a time in the future, or send now.');
        }
        $text = trim($draft->message);
        if ($text === '' || mb_strlen($text) > SmsDraft::MAX_CHARACTERS) {
            throw new NotificationRefused('Write a message of up to '.SmsDraft::MAX_CHARACTERS.' characters.');
        }

        return $user;
    }

    private function request(SchoolUser $user, SmsDraft $draft): NotificationRequest
    {
        $recipients = match ($draft->audience) {
            'individual' => [RecipientSpec::phone((string) $draft->phone, $draft->label)],
            'guardian' => [RecipientSpec::guardian((string) $draft->targetId)],
            'class' => [RecipientSpec::group('class', ['section' => (string) $draft->targetId])],
            'level' => [RecipientSpec::group('level', ['class_level' => (string) $draft->targetId])],
            default => [RecipientSpec::group($draft->audience)],
        };

        return new NotificationRequest(NotificationTypes::SMS_MESSAGE, $recipients, 'sms', ['message' => trim($draft->message)], [Channel::Sms],
            $draft->emergency ? Priority::Emergency : Priority::Normal, $draft->scheduledFor, 'compose:'.$user->id.':'.$draft->idempotencyKey,
            billing: Billing::School, sender: $user, audience: $draft->audience === 'guardian' ? 'individual' : $draft->audience);
    }
}
