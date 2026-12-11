<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use App\Integrations\Sms\FakeSmsProvider;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Enrollment\Actions\Enrollments;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Notifications\Actions\SmsDraft;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\LedgerActor;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Str;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Records;
use Tests\Fixtures\Students\Learners;

/**
 * Prompt 18 fixtures: a provisioned school with SMS (and Emergency SMS) active, credits allocated through the real
 * ledger, a class whose learners have guardians with phones. Fake, Liberian-plausible names and numbers.
 */
final class Sms
{
    public const FEATURES = ['sms', 'sms.emergency', 'platform.sms'];

    public static function school(string $label, bool $withSms = true): Tenant
    {
        $tenant = Records::school($label);
        Features::enable($tenant, ...Learners::FEATURES);
        if ($withSms) {
            Features::enable($tenant, ...self::FEATURES);
        }

        return $tenant;
    }

    public static function admin(Tenant $tenant): SchoolUser
    {
        return Records::admin($tenant);
    }

    /** An administrator who may also send Emergency SMS (sms.emergency is segregated: granted individually). */
    public static function emergencySender(Tenant $tenant): SchoolUser
    {
        $user = Identities::schoolUser($tenant, [], ['school_administrator' => 100, 'p18_emergency_'.Str::lower(Str::random(5)) => null]);
        Identities::in($tenant, function () use ($user) {
            $role = $user->roles()->where('key', 'like', 'p18_emergency_%')->firstOrFail();
            $role->permissions()->attach(Permission::query()->where('key', 'sms.emergency')->value('id'));
        });

        return $user;
    }

    public static function allocate(Tenant $tenant, int $credits): void
    {
        $ledger = app(CreditLedger::class);
        $ledger->allocate($ledger->schoolAccount($tenant->id), EntryType::TopupAllocation, $credits, new LedgerActor('platform', (string) Str::ulid(), 'Test allocator'), ['reference' => 'TEST-'.Str::upper(Str::random(6))]);
    }

    public static function allocatePlatform(int $credits): void
    {
        $ledger = app(CreditLedger::class);
        $ledger->allocate($ledger->platformAccount(), EntryType::TopupAllocation, $credits, new LedgerActor('platform', (string) Str::ulid(), 'Test allocator'), ['reference' => 'TEST-PLATFORM']);
    }

    public static function balance(Tenant $tenant): int
    {
        $ledger = app(CreditLedger::class);

        return $ledger->balance($ledger->schoolAccount($tenant->id));
    }

    /**
     * A Grade 10A class with $count learners, each with one guardian whose phone is 0777 1xx xxx (distinct). Runs the
     * real registration and enrolment actions inside the school.
     *
     * @return array{0: ClassSection, 1: list<Student>}
     */
    public static function classWithGuardians(Tenant $tenant, SchoolUser $admin, int $count, string $section = 'Grade 10A'): array
    {
        return Identities::in($tenant, function () use ($tenant, $admin, $count, $section) {
            $class = ClassSection::query()->where('name', $section)->first() ?? Records::section($admin, $section);
            $students = [];
            $names = ['Kollie', 'Flomo', 'Sumo', 'Weah', 'Doe', 'Toe', 'Kpoto', 'Gbatu', 'Zogbaye', 'Johnson', 'Kamara', 'Kromah'];
            for ($i = 0; $i < $count; $i++) {
                $last = $names[$i % count($names)];
                $input = Learners::input(['first_name' => 'Learner'.Str::upper(Str::random(4)), 'last_name' => $last, 'date_of_birth' => '2011-0'.(1 + $i % 9).'-1'.($i % 9),
                    'guardians' => [['first_name' => 'Parent'.$i, 'last_name' => $last, 'relationship' => 'mother', 'phone' => sprintf('0777%06d', 100000 + $i * 7 + crc32($section) % 1000), 'primary' => '1']]]);
                $student = Learners::register($tenant, $admin, $input);
                app(Enrollments::class)->enroll($admin, $student, $class, '2026-09-01');
                $students[] = $student;
            }

            return [$class, $students];
        });
    }

    /** @param array<string, mixed> $overrides */
    public static function draft(string $audience, string $message, array $overrides = []): SmsDraft
    {
        return new SmsDraft($audience, $message, (string) ($overrides['key'] ?? Str::ulid()), $overrides['phone'] ?? null, $overrides['label'] ?? null,
            $overrides['target'] ?? null, (bool) ($overrides['emergency'] ?? false), $overrides['scheduledFor'] ?? null);
    }

    public static function fake(): FakeSmsProvider
    {
        return app(FakeSmsProvider::class);
    }

    public static function platformAdmin(array $permissions = ['sms.view', 'sms.allocate']): CentralUser
    {
        return Features::platformUser($permissions);
    }
}
