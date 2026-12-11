<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Recipients;

/**
 * One person (or number) a notification goes to, with what each channel needs: a phone for SMS, an email address for
 * email, a user account for in-app and push. Personal data stays in memory and in the encrypted delivery row only.
 */
final readonly class ResolvedRecipient
{
    public function __construct(
        public string $kind,
        public ?string $id,
        public string $label,
        #[\SensitiveParameter] public ?string $phone = null,
        #[\SensitiveParameter] public ?string $email = null,
        public ?string $userId = null,
    ) {}

    /** The key that makes one delivery per recipient and channel (unique index): by address for SMS and email. */
    public function key(string $channel): string
    {
        // A recipient without the address is keyed as a person, so each one keeps its own "skipped" row (§12.3).
        $basis = match (true) {
            $channel === 'sms' && $this->phone !== null => 'phone:'.$this->phone,
            $channel === 'email' && $this->email !== null => 'email:'.mb_strtolower($this->email),
            $channel === 'sms', $channel === 'email' => 'none:'.$this->kind.':'.($this->id ?? $this->label),
            default => 'user:'.$this->userId,
        };

        return hash_hmac('sha256', $basis, (string) config('app.key'));
    }

    public function hint(string $channel): ?string
    {
        return match ($channel) {
            'sms' => $this->phone === null ? null : substr($this->phone, 0, 4).' •••• '.substr($this->phone, -4),
            'email' => $this->email === null ? null : mb_substr($this->email, 0, 1).'•••@'.(explode('@', $this->email)[1] ?? ''),
            default => null,
        };
    }
}
