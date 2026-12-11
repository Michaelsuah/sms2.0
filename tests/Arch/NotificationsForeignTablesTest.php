<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 18 architecture review, finding 1 (ADR 0023 §2a [IMPL-REC]): the Notification Engine and the SMS credit
// modules read a few tables of other modules directly, read-only, inside the same database (who receives a message;
// names for the platform console). This test pins that list, so a new foreign table needs a deliberate change here
// and in the ADR, and refuses any write to a foreign table. Moving these reads to module APIs is follow-up P18-F5.

const P18_OWN_TABLE = '/^(notification_|notifications$|sms_|platform_notification|platform_sms_|push_subscriptions$|scheduled_notifications$|fake_sms_outbox$)/';

const P18_FOREIGN_READS = [
    // School database: recipients (SchoolDirectory) and the staff → account link (DeliveryRunner).
    'users', 'guardians', 'student_guardians', 'enrollments', 'class_sections', 'staff',
    // Central database: names and places for the platform console and reports; the applicant contact for onboarding notices.
    'tenants', 'schools', 'districts', 'counties', 'central_users', 'onboarding_records',
];

/** @return array<string, list<string>> table => statements that use it, for every query-builder table in the two modules */
function p18TableStatements(): array
{
    $found = [];
    $files = Finder::create()->files()->name('*.php')->in([dirname(__DIR__, 2).'/app/Modules/Notifications', dirname(__DIR__, 2).'/app/Modules/SmsCredits']);
    foreach ($files as $file) {
        foreach (explode(';', $file->getContents()) as $statement) {
            if (preg_match_all("/(?:table|join|leftJoin)\\('([a-z_]+)(?: as [a-z]+)?'/", $statement, $m) > 0) {
                foreach ($m[1] as $table) {
                    $found[$table][] = $file->getFilename().': '.trim(preg_replace('/\s+/', ' ', $statement) ?? '');
                }
            }
        }
    }

    return $found;
}

test('the engine and the credit modules read only the recorded foreign tables', function () {
    $foreign = array_values(array_filter(array_keys(p18TableStatements()), fn (string $t) => preg_match(P18_OWN_TABLE, $t) !== 1));
    sort($foreign);
    $allowed = P18_FOREIGN_READS;
    sort($allowed);

    expect(array_values(array_diff($foreign, $allowed)))->toBe([]);
});

test('no statement of the engine or the credit modules writes to another module\'s table', function () {
    $writes = [];
    foreach (p18TableStatements() as $table => $statements) {
        if (preg_match(P18_OWN_TABLE, $table) === 1) {
            continue;
        }
        foreach ($statements as $statement) {
            if (preg_match('/->(insert|insertOrIgnore|insertGetId|update|updateOrInsert|upsert|delete|truncate|increment|decrement)\(/', $statement) === 1) {
                $writes[] = "{$table}: {$statement}";
            }
        }
    }

    expect($writes)->toBe([]);
});
