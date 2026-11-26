<?php

declare(strict_types=1);

use App\Support\Logging\RedactingProcessor;
use App\Support\Logging\Redactor;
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

test('the configured list covers phone, date of birth, names and secrets', function () {
    $config = require dirname(__DIR__, 3).'/config/alt.php';

    expect($config['logging']['redact_keys'])->toContain('phone', 'dob', 'date_of_birth', 'first_name', 'last_name', 'password', 'mfa_secret', 'payment_details');
});
