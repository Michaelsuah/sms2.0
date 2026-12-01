<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Catalog;

use App\Support\Audit\AuditDomain;

/** One grantable action of the platform-defined permission catalog (§16, AUZ-02). Keys are permanent. */
final readonly class PermissionDefinition
{
    public function __construct(
        public AuditDomain $domain,
        public string $key,
        public string $featureKey,
        public string $description,
        public bool $requiresMfa,
        public bool $segregated,
    ) {}

    /** domain.key, for messages and the generated catalog document. */
    public function qualifiedKey(): string
    {
        return $this->domain->value.'.'.$this->key;
    }
}
