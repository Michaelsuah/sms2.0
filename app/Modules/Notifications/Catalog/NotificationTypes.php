<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Catalog;

use App\Modules\Notifications\Engine\Channel;
use InvalidArgumentException;

/**
 * The notification types the engine knows (§12.2, §12.6, §22; ADR 0023 §4). Each has the channels the platform allows,
 * the default channels, and plain-English default templates. Schools edit the templates and choose channels within what
 * the platform allows (§22 "SMS templates for common notification types", "notification channel preference per
 * notification type, where the platform allows a choice"); platform types use the defaults.
 *
 * Placeholders are {name}. {recipient_name} and {school_name} are always available; each type lists the others. Later
 * prompts add their types here (attendance, finance, examinations, …) with their own default wording.
 *
 * Keys are permanent.
 */
final class NotificationTypes
{
    public const SMS_MESSAGE = 'sms.message';

    public const FEATURE_NOTICE = 'features.notice';

    public const LIFECYCLE_NOTICE = 'lifecycle.notice';

    public const SMS_EMERGENCY_USED = 'sms.emergency_used';

    public const SMS_LOW_BALANCE = 'sms.low_balance';

    public const ONBOARDING_STATUS = 'onboarding.status';

    public const IDENTITY_REVIEW = 'identity.review_requested';

    public const IDENTITY_CHANGE = 'identity.change_requested';

    public const IDENTITY_PENDING = 'identity.pending_registrations';

    public const SMS_PLATFORM_ALERT = 'sms.platform_alert';

    public const COMMON_PLACEHOLDERS = ['recipient_name', 'school_name'];

    /**
     * key => [name, store (school|platform), allowed channels, default channels, placeholders, templates, configurable]
     * templates: channel => [subject|null, body]
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>, 3: list<string>, 4: list<string>, 5: array<string, array{0: string|null, 1: string}>, 6: bool}>
     */
    private const TYPES = [
        self::SMS_MESSAGE => ['SMS written by a sender', 'school', ['sms'], ['sms'], ['message'],
            ['sms' => [null, '{message}']], false],
        self::FEATURE_NOTICE => ['Feature switched on, off or made read-only (§8.7.4)', 'school', ['in_app', 'email', 'sms', 'push'], ['in_app', 'email'], ['feature', 'summary'],
            ['in_app' => ['{feature}: a change for your school', '{summary}'], 'email' => ['{feature}: a change for your school', "Dear {recipient_name},\n\n{summary}\n\nAfroLandTech"],
                'sms' => [null, 'AfroLandTech: {feature} has changed for {school_name}. Sign in to read the details.'], 'push' => ['{feature}', 'A change for your school. Open to read it.']], true],
        self::LIFECYCLE_NOTICE => ['School account and data notices (D-24, D-46)', 'school', ['in_app', 'email', 'sms'], ['in_app', 'email'], ['title', 'message'],
            ['in_app' => ['{title}', '{message}'], 'email' => ['{title}', "Dear {recipient_name},\n\n{message}\n\nAfroLandTech"],
                'sms' => [null, 'AfroLandTech: an important notice about {school_name}. Sign in to read it.']], true],
        self::SMS_EMERGENCY_USED => ['Emergency SMS used beyond the balance (D-31)', 'school', ['in_app', 'email', 'sms'], ['in_app', 'email'], ['quantity', 'term', 'used', 'allowance', 'balance'],
            ['in_app' => ['Emergency SMS used beyond your balance', 'An Emergency SMS used {quantity} credits beyond your SMS balance in {term}. Emergency use this term: {used} of {allowance} credits. Your balance is now {balance}; it is recovered from your next credit allocation.'],
                'email' => ['Emergency SMS used beyond your balance', "Dear {recipient_name},\n\nAn Emergency SMS used {quantity} credits beyond the SMS balance of {school_name} in {term}. Emergency use this term: {used} of {allowance} credits. Your balance is now {balance}; it is recovered from your next credit allocation.\n\nAfroLandTech"],
                'sms' => [null, 'AfroLandTech: an Emergency SMS used {quantity} credits beyond your balance. Balance now {balance}.']], true],
        self::SMS_LOW_BALANCE => ['SMS balance is low', 'school', ['in_app', 'email', 'sms'], ['in_app', 'email'], ['balance', 'threshold'],
            ['in_app' => ['Your SMS balance is low', 'Your school has {balance} SMS credits left (your alert level is {threshold}). Ask AfroLandTech for a top-up before messages are refused.'],
                'email' => ['Your SMS balance is low', "Dear {recipient_name},\n\n{school_name} has {balance} SMS credits left (your alert level is {threshold}). Ask AfroLandTech for a top-up before messages are refused.\n\nAfroLandTech"],
                'sms' => [null, 'AfroLandTech: {school_name} has {balance} SMS credits left. Ask for a top-up.']], true],
        self::ONBOARDING_STATUS => ['Onboarding application status to the applicant (§15.7)', 'platform', ['email', 'sms'], ['email', 'sms'], ['reference', 'message'],
            ['email' => ['Your AfroLandTech school application {reference}', "Hello {recipient_name},\n\n{message}\n\nReference: {reference}\n\nAfroLandTech"],
                'sms' => [null, 'AfroLandTech: {message} Ref {reference}.']], false],
        self::IDENTITY_REVIEW => ['Possible duplicate learner to review (§10.2.2)', 'platform', ['in_app', 'email'], ['in_app', 'email'], ['item'],
            ['in_app' => ['A possible duplicate learner needs review', 'A school registered a learner who may already have a Learner ID. Open the identity review queue (item {item}).'],
                'email' => ['A possible duplicate learner needs review', "Dear {recipient_name},\n\nA school registered a learner who may already have a Learner ID. Please open the identity review queue (item {item}).\n\nAfroLandTech"]], false],
        self::IDENTITY_CHANGE => ['Learner identity change requested (§10.2.2 G)', 'platform', ['in_app', 'email'], ['in_app', 'email'], ['item', 'kind'],
            ['in_app' => ['A learner identity change was requested', 'A school asked for a {kind} of learner identity records (request {item}).'],
                'email' => ['A learner identity change was requested', "Dear {recipient_name},\n\nA school asked for a {kind} of learner identity records (request {item}). Please review it.\n\nAfroLandTech"]], false],
        self::IDENTITY_PENDING => ['Registrations left unfinished (P16-F11)', 'platform', ['in_app', 'email'], ['in_app'], ['count'],
            ['in_app' => ['Unfinished learner registrations', '{count} learner registrations were started more than a day ago and never finished. Review them in the identity review queue.'],
                'email' => ['Unfinished learner registrations', "Dear {recipient_name},\n\n{count} learner registrations were started more than a day ago and never finished. Please review them.\n\nAfroLandTech"]], false],
        self::SMS_PLATFORM_ALERT => ['SMS credit alert for AfroLandTech (§12.5)', 'platform', ['in_app', 'email'], ['in_app', 'email'], ['title', 'message'],
            ['in_app' => ['{title}', '{message}'], 'email' => ['{title}', "Dear {recipient_name},\n\n{message}\n\nAfroLandTech SMS 2.0"]], false],
    ];

    public static function exists(string $key): bool
    {
        return isset(self::TYPES[$key]);
    }

    public static function name(string $key): string
    {
        return self::type($key)[0];
    }

    public static function isPlatform(string $key): bool
    {
        return self::type($key)[1] === 'platform';
    }

    /** @return list<Channel> */
    public static function allowed(string $key): array
    {
        return Channel::ordered(self::type($key)[2]);
    }

    /** @return list<Channel> */
    public static function defaults(string $key): array
    {
        return Channel::ordered(self::type($key)[3]);
    }

    /** @return list<string> */
    public static function placeholders(string $key): array
    {
        return [...self::COMMON_PLACEHOLDERS, ...self::type($key)[4]];
    }

    /** @return array{0: string|null, 1: string}|null */
    public static function template(string $key, Channel $channel): ?array
    {
        return self::type($key)[5][$channel->value] ?? null;
    }

    /** Whether the school may change the channels and wording of this type (§22). */
    public static function configurable(string $key): bool
    {
        return self::type($key)[6];
    }

    /** @return list<string> school types a school can configure */
    public static function schoolConfigurable(): array
    {
        return array_keys(array_filter(self::TYPES, fn (array $t) => $t[1] === 'school' && $t[6]));
    }

    /** @return list<array{0: string, 1: string, 2: string|null, 3: string}> [type, channel, subject, body] seeded in each school */
    public static function defaultsForSchools(): array
    {
        $rows = [];
        foreach (self::schoolConfigurable() as $key) {
            foreach (self::TYPES[$key][5] as $channel => [$subject, $body]) {
                $rows[] = [$key, $channel, $subject, $body];
            }
        }

        return $rows;
    }

    /** @return array{0: string, 1: string, 2: list<string>, 3: list<string>, 4: list<string>, 5: array<string, array{0: string|null, 1: string}>, 6: bool} */
    private static function type(string $key): array
    {
        return self::TYPES[$key] ?? throw new InvalidArgumentException('Unknown notification type.');
    }
}
