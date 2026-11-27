<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Models\TenantStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Tenancy\IsoRecord;
use Tests\Fixtures\Tenancy\SchoolUser;
use Tests\Isolation\Support\Schools;

// TEN-03, TEN-06, §9.9, §18.1, §33.6: an HTTP request authenticated for school A can never read or write school B.

uses(RefreshDatabase::class);

beforeEach(function () {
    Route::middleware(['web', 'tenant'])->group(function () {
        Route::get('/_iso/records/{id}', fn (string $id) => ['label' => IsoRecord::query()->findOrFail($id)->label]);
        Route::put('/_iso/records/{id}', function (Request $request, string $id) {
            IsoRecord::query()->findOrFail($id)->update(['label' => (string) $request->input('label')]);

            return ['ok' => true];
        });
    });
    Route::middleware(['web', 'tenant:subscription'])->get('/_iso/subscription', fn () => ['ok' => true]);

    [$this->a, $this->recordA] = Schools::provision('a');
    [$this->b, $this->recordB] = Schools::provision('b');
    $this->userA = SchoolUser::of($this->a->id);
});

test('a user of school A reads A\'s record', function () {
    $this->actingAs($this->userA)->get('/_iso/records/'.$this->recordA->id)->assertOk()->assertJson(['label' => 'record of a']);
});

test('a user of school A cannot read B\'s record by changing the ID', function () {
    $this->actingAs($this->userA)->get('/_iso/records/'.$this->recordB->id)->assertNotFound();
});

test('a user of school A cannot write B\'s record by changing the ID', function () {
    $this->actingAs($this->userA)->put('/_iso/records/'.$this->recordB->id, ['label' => 'tampered'])->assertNotFound();

    expect(Schools::label($this->b, $this->recordB->id))->toBe('record of b');
});

test('naming school B in the query, a header or a cookie never changes the resolved school', function () {
    $this->actingAs($this->userA)
        ->withHeader('X-Tenant', $this->b->id)
        ->withCookie('tenant', $this->b->id)
        ->get('/_iso/records/'.$this->recordB->id.'?tenant='.$this->b->id.'&tenant_id='.$this->b->id)
        ->assertNotFound();
});

test('a session first used for school A is refused when it arrives for school B', function () {
    $this->actingAs($this->userA)->get('/_iso/records/'.$this->recordA->id)->assertOk();

    $this->actingAs(SchoolUser::of($this->b->id))->get('/_iso/records/'.$this->recordB->id)->assertForbidden();
});

test('a request without a school, or for an unknown school, is refused and never falls back to a database', function () {
    $this->actingAs(SchoolUser::of(null))->get('/_iso/records/'.$this->recordA->id)->assertNotFound();
    $this->actingAs(SchoolUser::of('01JD0000000000000000000000'))->get('/_iso/records/'.$this->recordA->id)->assertNotFound();
    $this->get('/_iso/records/'.$this->recordA->id)->assertNotFound();
});

test('status gate: Cancellation Requested keeps normal access', function () {
    app(ChangeTenantStatus::class)($this->a, TenantStatus::CancellationRequested, 'School asked to cancel');

    $this->actingAs($this->userA)->get('/_iso/records/'.$this->recordA->id)->assertOk();
});

test('status gate: Suspended is refused, except for the subscription routes', function () {
    app(ChangeTenantStatus::class)($this->a, TenantStatus::Suspended, 'Unpaid subscription');

    $this->actingAs($this->userA)->get('/_iso/records/'.$this->recordA->id)->assertForbidden();
    $this->actingAs($this->userA)->get('/_iso/subscription')->assertOk();
});

test('status gate: Archived, Pending Deletion and Deleted are refused, including the subscription routes', function () {
    $change = app(ChangeTenantStatus::class);
    $change($this->a, TenantStatus::Suspended, 'Cancelled');
    $change($this->a, TenantStatus::Archived, 'Retention period');

    $this->actingAs($this->userA)->get('/_iso/records/'.$this->recordA->id)->assertForbidden();
    $this->actingAs($this->userA)->get('/_iso/subscription')->assertForbidden();

    $change($this->a, TenantStatus::PendingDeletion, 'Deletion approved');
    $this->actingAs($this->userA)->get('/_iso/subscription')->assertForbidden();

    $change($this->a, TenantStatus::Deleted, 'Deleted');
    $this->actingAs($this->userA)->get('/_iso/records/'.$this->recordA->id)->assertForbidden();
});
