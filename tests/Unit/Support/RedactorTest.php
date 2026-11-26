<?php

declare(strict_types=1);

use App\Support\Logging\RedactingProcessor;
use App\Support\Logging\Redactor;
use Illuminate\Support\Collection;
use Monolog\Level;
use Monolog\LogRecord;

// Prompt 04 task 9 (SEC-10, §24): personal and secret keys never reach the logs.

$keys = ['password', 'phone', 'date_of_birth', 'first_name', 'mfa_secret'];

test('sensitive keys are masked at any depth and case', function () use ($keys) {
    $redacted = (new Redactor($keys))->redact([
        'Phone' => '+231770000000',
        'user' => ['first-name' => 'Ama', 'role' => 'teacher', 'meta' => ['Date_Of_Birth' => '2010-01-01']],
        'count' => 3,
    ]);

    expect($redacted)->toBe([
        'Phone' => Redactor::MASK,
        'user' => ['first-name' => Redactor::MASK, 'role' => 'teacher', 'meta' => ['Date_Of_Birth' => Redactor::MASK]],
        'count' => 3,
    ]);
});

test('the Monolog processor redacts context and extra', function () use ($keys) {
    $record = new LogRecord(new DateTimeImmutable, 'test', Level::Info, 'signed in', ['password' => 'x', 'ok' => 1], ['phone' => 'y']);
    $out = (new RedactingProcessor(new Redactor($keys)))($record);

    expect($out->context)->toBe(['password' => Redactor::MASK, 'ok' => 1])
        ->and($out->extra)->toBe(['phone' => Redactor::MASK]);
});

test('the configured lists cover phone, date of birth, names and secrets', function () {
    $config = require dirname(__DIR__, 3).'/config/alt.php';
    $redactor = new Redactor($config['logging']['redact_keys'], $config['logging']['redact_stems'], $config['logging']['redact_suffixes']);

    foreach (['phone', 'guardian_phone', 'dob', 'date_of_birth', 'first_name', 'last_name', 'name', 'email', 'password', 'mfa_secret', 'payment_details', 'access_token', 'ip_address'] as $key) {
        expect($redactor->isSensitive($key))->toBeTrue("{$key} should be redacted");
    }
    expect($redactor->isSensitive('class'))->toBeFalse();
});

test('stems, suffixes and camelCase keys are caught', function () {
    $redactor = new Redactor(['name'], ['token', 'phone', 'secret'], ['_name']);

    expect($redactor->redact(['access_token' => 'a', 'guardianPhone' => 'b', 'client_secret' => 'c', 'student_name' => 'd', 'name' => 'e', 'class' => 'f']))
        ->toBe(['access_token' => Redactor::MASK, 'guardianPhone' => Redactor::MASK, 'client_secret' => Redactor::MASK, 'student_name' => Redactor::MASK, 'name' => Redactor::MASK, 'class' => 'f']);
});

test('objects are never passed through: collections, JSON-serialisable and Stringable DTOs are redacted', function () {
    $redactor = new Redactor(['phone']);
    $dto = new class implements Stringable
    {
        public string $phone = '+231770000000';

        public string $role = 'teacher';

        public function __toString(): string
        {
            return 'dto';
        }
    };
    $json = new class implements JsonSerializable
    {
        public function jsonSerialize(): array
        {
            return ['phone' => 'x', 'ok' => 1];
        }
    };

    $out = $redactor->redact(['c' => new Collection([['phone' => 'y']]), 'dto' => $dto, 'j' => $json, 'e' => new RuntimeException('kept')]);

    expect($out['c'])->toBe([['phone' => Redactor::MASK]])
        ->and($out['dto']['phone'])->toBe(Redactor::MASK)
        ->and($out['dto']['role'])->toBe('teacher')
        ->and($out['j'])->toBe(['phone' => Redactor::MASK, 'ok' => 1])
        ->and($out['e'])->toBeInstanceOf(RuntimeException::class);
});
