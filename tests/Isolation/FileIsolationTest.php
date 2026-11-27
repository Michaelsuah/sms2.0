<?php

declare(strict_types=1);

use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Support\Audit\TenantAuditEvent;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use App\Support\Files\TenantFileObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Tenancy\SchoolUser;
use Tests\Isolation\Support\Schools;

// TEN-06, FS-01, P04-F9: school files are stored under the school, and a signed link for A fails when B is resolved.

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    [$this->a] = Schools::provision('a');
    [$this->b] = Schools::provision('b');
    $this->userA = SchoolUser::of($this->a->id);
});

function storeSchoolFile(object $test): array
{
    return Schools::in($test->a, function () use ($test) {
        $file = app(FileStore::class)->put('%PDF-1.4 school fixture', new StoredFile('reports', 'pdf', 'reports.view', 'export'), by: $test->userA);

        return [$file, app(FileStore::class)->temporaryUrl($file, $test->userA)];
    }, ResolutionPurpose::Request);
}

test('a school file is stored in the school database under the school path', function () {
    [$file] = storeSchoolFile($this);

    expect($file)->toBeInstanceOf(TenantFileObject::class)
        ->and($file->path)->toStartWith($this->a->key.'/')
        ->and(Schools::in($this->a, fn () => TenantFileObject::query()->whereKey($file->id)->exists()))->toBeTrue()
        ->and(Schools::in($this->b, fn () => TenantFileObject::query()->whereKey($file->id)->exists()))->toBeFalse();
});

test('the owner downloads it through the school download path (P04-F9)', function () {
    [, $url] = storeSchoolFile($this);

    $response = $this->actingAs($this->userA)->get($url)->assertOk();

    expect($response->getContent())->toBe('%PDF-1.4 school fixture')
        ->and(Schools::in($this->a, fn () => TenantAuditEvent::query()->where('action', 'file.downloaded')->count()))->toBe(1);
});

test('A\'s signed link fails when B is the resolved school', function () {
    [, $url] = storeSchoolFile($this);
    $userB = SchoolUser::of($this->b->id);

    // The link is bound to user A; B's user is refused first by user binding, and with a copy of A's user ID ...
    $this->actingAs($userB)->get($url)->assertNotFound();

    // ... and even as the same user identity, a session resolved to B finds no file of A.
    $this->userA->schoolTenantId = $this->b->id;
    $this->actingAs($this->userA)->get($url)->assertNotFound();
});

test('a school link without any resolved school finds nothing', function () {
    [, $url] = storeSchoolFile($this);
    $this->userA->schoolTenantId = null;

    $this->actingAs($this->userA)->get($url)->assertNotFound();
});
