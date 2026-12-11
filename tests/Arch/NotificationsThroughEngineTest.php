<?php

declare(strict_types=1);

use Tests\Fixtures\Notifications\DirectSending;

// Prompt 18 AC1 (NOT-01, §12 "every module raises notification requests to the engine and never sends directly"): the
// scan (tests/Fixtures/Notifications/DirectSending.php) and its self-tests.

test('the scan finds every way of sending directly', function (string $code) {
    expect(DirectSending::in("<?php namespace App\\Modules\\Example; {$code}"))->not->toBe([]);
})->with([
    'use Illuminate\Support\Facades\Mail;',
    'Mail::raw("x", fn ($m) => $m->to("a@b.c"));',
    '\Illuminate\Support\Facades\Mail::to("a@b.c");',
    'use Illuminate\Notifications\Notification;',
    'Notification::send($users, $n);',
    'use App\Integrations\Sms\FakeSmsProvider;',
    'function x(\App\Integrations\Sms\SmsProviders $p) {}',
    'use App\Integrations\Push\WebPushProvider;',
    'use Minishlink\WebPush\WebPush;',
    'mail("a@b.c", "s", "b");',
    '$user->notify(new X);',
]);

test('the scan allows raising requests to the engine and a module\'s own notify() helper', function () {
    $code = '<?php namespace App\Modules\Example; use App\Modules\Notifications\Engine\NotificationEngine; '
        .'final class A { private function notify(): void {} public function b(NotificationEngine $e): void { $this->notify(); $e->raise($r); } }';
    expect(DirectSending::in($code))->toBe([]);
});

test('AC1: no module, support or HTTP code sends mail, SMS or push directly; everything goes through the engine', function () {
    expect(DirectSending::violations(dirname(__DIR__, 2)))->toBe([]);
});
