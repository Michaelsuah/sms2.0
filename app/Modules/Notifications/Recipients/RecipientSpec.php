<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Recipients;

use InvalidArgumentException;

/**
 * Who a notification is for, as the raising module names it (NOT-01): ids and groups, resolved by the engine at
 * processing time (§12.2). A module never looks up phone numbers or email addresses itself.
 *
 * School store: user, guardian, staff, phone, group (class, level, parents, staff, teachers, school, holders).
 * Platform store: central_user, contact (an applicant's email/phone), group holders (central permissions).
 */
final readonly class RecipientSpec
{
    public const GROUPS = ['class', 'level', 'parents', 'staff', 'teachers', 'school', 'holders'];

    /** @param array<string, mixed> $params */
    private function __construct(public string $kind, public ?string $id = null, public array $params = []) {}

    public static function user(string $id): self
    {
        return new self('user', $id);
    }

    public static function guardian(string $id): self
    {
        return new self('guardian', $id);
    }

    public static function staff(string $id): self
    {
        return new self('staff', $id);
    }

    /** A number typed by the sender (individual SMS). */
    public static function phone(#[\SensitiveParameter] string $number, ?string $label = null): self
    {
        return new self('phone', null, ['number' => $number, 'label' => $label]);
    }

    /**
     * @param  string  $group  one of GROUPS
     * @param  array<string, mixed>  $params  class: section; level: class_level; holders: permissions, roles
     */
    public static function group(string $group, array $params = []): self
    {
        if (! in_array($group, self::GROUPS, true)) {
            throw new InvalidArgumentException('Unknown recipient group.');
        }

        return new self('group:'.$group, null, $params);
    }

    public static function centralUser(string $id): self
    {
        return new self('central_user', $id);
    }

    /** Someone with no account (an onboarding applicant): name, email and/or phone. */
    public static function contact(string $name, #[\SensitiveParameter] ?string $email = null, #[\SensitiveParameter] ?string $phone = null): self
    {
        return new self('contact', null, ['name' => $name, 'email' => $email, 'phone' => $phone]);
    }

    /** @return array{kind: string, id: string|null, params: array<string, mixed>} */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'id' => $this->id, 'params' => $this->params];
    }

    /** @param array{kind: string, id?: string|null, params?: array<string, mixed>} $row */
    public static function fromArray(array $row): self
    {
        return new self((string) $row['kind'], $row['id'] ?? null, (array) ($row['params'] ?? []));
    }

    public function groupName(): ?string
    {
        return str_starts_with($this->kind, 'group:') ? substr($this->kind, 6) : null;
    }
}
