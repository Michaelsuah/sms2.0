<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use PhpToken;
use Symfony\Component\Finder\Finder;

/**
 * Prompt 18 AC1 (NOT-01, §12 "every module raises notification requests to the engine and never sends directly"): the
 * token scan used by tests/Arch/NotificationsThroughEngineTest.php and tests/Acceptance/Prompt18/Ac1EngineOnlyTest.php.
 * Outside the Notification Engine (app/Modules/Notifications) and the provider adapters (app/Integrations), no code
 * sends mail, SMS or push itself: no Mail or Notification facade, no Illuminate mail/notification classes, no SMS or
 * push provider, no web-push library, no PHP mail(), no Notifiable ->notify(). Modules raise requests to the engine.
 */
final class DirectSending
{
    public const FORBIDDEN_PREFIXES = [
        'Illuminate\Support\Facades\Mail', 'Illuminate\Mail\\', 'Illuminate\Support\Facades\Notification', 'Illuminate\Notifications\\',
        'App\Integrations\Sms\\', 'App\Integrations\Push\\', 'Minishlink\\', 'Symfony\Component\Mailer\\',
    ];

    /** @return list<string> what in $source sends directly, with its line */
    public static function in(string $source): array
    {
        $found = [];
        $tokens = PhpToken::tokenize($source);
        foreach ($tokens as $i => $token) {
            for ($k = $i + 1; isset($tokens[$k]) && $tokens[$k]->isIgnorable(); $k++);
            $next = $tokens[$k] ?? null;
            for ($j = $i - 1; $j >= 0 && $tokens[$j]->isIgnorable(); $j--);
            $previous = $tokens[$j] ?? null;

            if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && ! $previous?->is(T_NAMESPACE)) {
                $name = ltrim($token->text, '\\');
                foreach (self::FORBIDDEN_PREFIXES as $prefix) {
                    if ($name === rtrim($prefix, '\\') || str_starts_with($name, $prefix)) {
                        $found[] = "{$name} on line {$token->line}";
                    }
                }
            }
            if ($token->is(T_STRING) && in_array($token->text, ['Mail', 'Notification'], true) && $next?->is(T_DOUBLE_COLON)) {
                $found[] = "{$token->text}:: on line {$token->line}";
            }
            if ($token->is(T_STRING) && strtolower($token->text) === 'mail' && $next?->is('(') && ! $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION])) {
                $found[] = "mail() on line {$token->line}";
            }
            if ($token->is(T_STRING) && $token->text === 'notify' && $next?->is('(') && $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                $receiver = $tokens[$j - 1] ?? null;
                if (! ($receiver?->is(T_VARIABLE) && $receiver->text === '$this')) {
                    $found[] = "->notify() on line {$token->line}";
                }
            }
        }

        return $found;
    }

    /** @return list<string> every direct send in app/Modules (except the engine), app/Support and app/Http */
    public static function violations(string $root): array
    {
        $violations = [];
        $files = Finder::create()->files()->name('*.php')->in([$root.'/app/Modules', $root.'/app/Support', $root.'/app/Http']);
        foreach ($files as $file) {
            $relative = str_replace($root.'/', '', $file->getPathname());
            if (str_starts_with($relative, 'app/Modules/Notifications/')) {
                continue;
            }
            foreach (self::in($file->getContents()) as $hit) {
                $violations[] = "{$relative}: {$hit}";
            }
        }
        sort($violations);

        return $violations;
    }
}
