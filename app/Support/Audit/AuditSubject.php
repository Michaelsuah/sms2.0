<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;

/** What the action was done to. */
final readonly class AuditSubject
{
    public function __construct(public string $type, public ?string $id = null) {}

    public static function of(string $type, string|int|null $id = null): self
    {
        return new self($type, $id === null ? null : (string) $id);
    }

    public static function fromModel(Model $model): self
    {
        $key = $model->getKey();

        return new self($model->getMorphClass(), $key === null ? null : (string) $key);
    }
}
