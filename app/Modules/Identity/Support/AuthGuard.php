<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Support\Audit\AuditDomain;

/**
 * The authentication guards (ADR 0009, §16.3). Platform and governance identities are central; staff, students and
 * parents are school identities, each with its own guard (Prompt 06 task 1).
 */
enum AuthGuard: string
{
    case Platform = 'platform';
    case Governance = 'governance';
    case School = 'school';
    case Student = 'student';
    case Parent = 'parent';

    public function isCentral(): bool
    {
        return $this === self::Platform || $this === self::Governance;
    }

    /** The §16.3 authorization domain the guard belongs to. */
    public function auditDomain(): AuditDomain
    {
        return match ($this) {
            self::Platform => AuditDomain::Platform,
            self::Governance => AuditDomain::Governance,
            default => AuditDomain::School,
        };
    }

    /** The domain value stored on login events and devices. */
    public function domain(): string
    {
        return $this->auditDomain()->value;
    }

    /** School user type served by this guard, or null for central guards. */
    public function userType(): ?string
    {
        return match ($this) {
            self::School => 'staff',
            self::Student => 'student',
            self::Parent => 'parent',
            default => null,
        };
    }

    public static function forUserType(string $type): self
    {
        return match ($type) {
            'staff' => self::School,
            'student' => self::Student,
            'parent' => self::Parent,
            default => throw new \InvalidArgumentException('Unknown school user type.'),
        };
    }

    /** Where the guard's login page lives: one page per domain; school, student and parent share the school page. */
    public function loginRoute(): string
    {
        return $this->isCentral() ? $this->value.'.login' : 'school.login';
    }

    public function homeRoute(): string
    {
        return $this->value.'.home';
    }

    public function route(string $name): string
    {
        return $this->value.'.'.$name;
    }

    /** URL prefix of the guard's routes. */
    public function prefix(): string
    {
        return match ($this) {
            self::Student => 'school/student',
            self::Parent => 'school/parent',
            default => $this->value,
        };
    }
}
