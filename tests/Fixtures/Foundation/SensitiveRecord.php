<?php

declare(strict_types=1);

namespace Tests\Fixtures\Foundation;

use App\Support\Database\CentralModel;
use App\Support\Encryption\SensitiveEncrypted;
use App\Support\Encryption\SensitiveEncryptedArray;

/** Fixture with the three §18.5 sensitive field kinds. Its table is a temporary table made by the test. */
final class SensitiveRecord extends CentralModel
{
    protected $table = 'p04_sensitive_records';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mfa_secret' => SensitiveEncrypted::class,
            'identity_document_number' => SensitiveEncrypted::class,
            'payment_details' => SensitiveEncryptedArray::class,
        ];
    }
}
