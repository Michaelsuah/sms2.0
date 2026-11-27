<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser as User;
use App\Support\Logging\RedactPersonalData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

// Code review N9 / security review S-1: redaction is proven through the real log channels, not only in isolation.

uses(RefreshDatabase::class);

function jsonLogLines(string $path): array
{
    return array_values(array_filter(array_map(
        fn (string $line) => json_decode($line, true),
        file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
    )));
}

beforeEach(function () {
    $this->logPath = storage_path('logs/p04-redaction-'.getmypid().'.log');
    @unlink($this->logPath);
    config(['logging.channels.json.path' => $this->logPath]);
    Log::forgetChannel('json');
});

afterEach(fn () => @unlink($this->logPath));

test('the json channel writes structured lines with the request ID and redacts personal keys', function () {
    Log::shareContext(['request_id' => '01JDTESTREQUEST00000000000']);
    Log::channel('json')->info('Guardian {guardian_phone} updated', [
        'guardian_phone' => '+231770000000',
        'access_token' => 'tok',
        'studentName' => 'Ama Kollie',
        'class' => 'Grade 7',
    ]);

    $line = jsonLogLines($this->logPath)[0];
    $raw = (string) file_get_contents($this->logPath);

    expect($line['context']['guardian_phone'])->toBe('[REDACTED]')
        ->and($line['context']['access_token'])->toBe('[REDACTED]')
        ->and($line['context']['studentName'])->toBe('[REDACTED]')
        ->and($line['context']['class'])->toBe('Grade 7')
        ->and($line['context']['request_id'])->toBe('01JDTESTREQUEST00000000000')
        ->and($raw)->not->toContain('+231770000000')
        ->and($raw)->not->toContain('Ama Kollie');
});

test('a model passed as log context is redacted, not written out (security review S-1)', function () {
    $user = User::factory()->create(['name' => 'Ama Kollie', 'email' => 'ama.kollie@example.lr']);

    Log::channel('json')->info('viewed', ['guardian' => $user, 'list' => collect([$user])]);
    $raw = (string) file_get_contents($this->logPath);

    expect($raw)->not->toContain('Ama Kollie')
        ->and($raw)->not->toContain('ama.kollie@example.lr')
        ->and(jsonLogLines($this->logPath)[0]['context']['guardian']['name'])->toBe('[REDACTED]');
});

test('every log channel that writes somewhere has the redaction tap', function (string $channel) {
    expect(config("logging.channels.{$channel}.tap"))->toContain(RedactPersonalData::class);
})->with(['json', 'single', 'daily', 'monthly', 'stderr', 'syslog', 'errorlog', 'slack', 'papertrail']);
