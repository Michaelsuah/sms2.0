<?php

declare(strict_types=1);

use App\Support\Encryption\FieldEncrypter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Foundation\SensitiveRecord;

// AC8: MFA secrets, identity documents and payment details use encrypted casts, with keys outside the
// repository (§18.5, SEC-01). The arch rule that forces the cast on such columns is tests/Arch/SensitiveFieldsTest.php.

uses(RefreshDatabase::class);

beforeEach(function () {
    Schema::create('p04_sensitive_records', function (Blueprint $table) {
        $table->temporary();
        $table->ulid('id')->primary();
        $table->text('mfa_secret')->nullable();
        $table->text('identity_document_number')->nullable();
        $table->text('payment_details')->nullable();
        $table->timestamps();
    });
});

test('the three sensitive field kinds round-trip and are ciphertext in the database', function () {
    $record = SensitiveRecord::create([
        'mfa_secret' => 'JBSWY3DPEHPK3PXP',
        'identity_document_number' => 'LBR-ID-778899',
        'payment_details' => ['wallet' => '0770000000', 'provider' => 'MM'],
    ]);

    $raw = (array) DB::table('p04_sensitive_records')->where('id', $record->id)->first();
    expect(implode('|', [$raw['mfa_secret'], $raw['identity_document_number'], $raw['payment_details']]))
        ->not->toContain('JBSWY3DPEHPK3PXP')->not->toContain('778899')->not->toContain('0770000000');

    $fresh = SensitiveRecord::query()->findOrFail($record->id);
    expect($fresh->mfa_secret)->toBe('JBSWY3DPEHPK3PXP')
        ->and($fresh->identity_document_number)->toBe('LBR-ID-778899')
        ->and($fresh->payment_details)->toBe(['wallet' => '0770000000', 'provider' => 'MM']);
});

test('the field key is separate from APP_KEY: APP_KEY cannot decrypt the fields', function () {
    $record = SensitiveRecord::create(['mfa_secret' => 'JBSWY3DPEHPK3PXP']);
    $raw = (string) DB::table('p04_sensitive_records')->where('id', $record->id)->value('mfa_secret');

    expect(fn () => decrypt($raw, false))->toThrow(DecryptException::class);
});

test('without a key the fields cannot be read or written (fail closed); APP_KEY is refused as the field key', function () {
    expect(fn () => (new FieldEncrypter(null))->encrypt('x'))->toThrow(RuntimeException::class, 'not configured')
        ->and(fn () => (new FieldEncrypter((string) config('app.key')))->encrypt('x'))->toThrow(RuntimeException::class, 'differ');
});

test('a previous key still decrypts during a rotation', function () {
    $old = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-GCM'));
    $new = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-GCM'));
    $payload = (new FieldEncrypter($old))->encrypt('secret');

    expect((new FieldEncrypter($new, [$old]))->decrypt($payload))->toBe('secret')
        ->and(fn () => (new FieldEncrypter($new))->decrypt($payload))->toThrow(DecryptException::class);
});

test('the key comes from the environment and no key value is committed to the repository', function () {
    $root = base_path();
    exec('git -C '.escapeshellarg($root).' grep -nE "ALT_FIELD_ENCRYPTION_KEY=base64:[A-Za-z0-9+/]{20}" -- . ":!vendor" 2>/dev/null', $hits);

    expect(file_get_contents($root.'/config/alt.php'))->toContain("env('ALT_FIELD_ENCRYPTION_KEY')")
        ->and($hits)->toBe([]);
});
