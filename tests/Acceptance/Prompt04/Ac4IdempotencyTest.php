<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser as User;
use App\Support\Idempotency\IdempotencyConflict;
use App\Support\Idempotency\IdempotencyKey;
use App\Support\Idempotency\IdempotencyStatus;
use App\Support\Idempotency\IdempotencyStore;
use App\Support\Idempotency\Outcome;
use App\Support\Idempotency\RequireIdempotencyKey;
use App\Support\Idempotency\RunOnce;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Foundation\CountsRuns;

// AC4: the idempotency store works for HTTP and jobs (IR-03, §14.3).

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::forever('p04-http-count', 0);
    Route::middleware('idempotent')->post('/_p04/payments', function () {
        $n = Cache::increment('p04-http-count');

        return response()->json(['payment' => 'P-'.$n, 'amount' => request('amount')], 201);
    });
    Route::middleware('idempotent')->post('/_p04/fails', fn () => throw new RuntimeException('provider down'));
    $this->user = User::factory()->create();
});

test('replaying a request returns the same response and does the work once', function () {
    $headers = ['Idempotency-Key' => 'key-0001-abcdef'];

    $first = $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '10.00'], $headers)->assertCreated();
    $second = $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '10.00'], $headers)->assertCreated();

    expect($second->json())->toBe($first->json())
        ->and($second->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and(Cache::get('p04-http-count'))->toBe(1);
});

test('the same key with a different payload gives 409', function () {
    $headers = ['Idempotency-Key' => 'key-0002-abcdef'];
    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '10.00'], $headers)->assertCreated();

    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '99.00'], $headers)
        ->assertStatus(409)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('title', 'Idempotency key reused');
    expect(Cache::get('p04-http-count'))->toBe(1);
});

test('a missing or malformed key is refused with 400, and a guest with 401', function () {
    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '1'])->assertStatus(400);
    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '1'], ['Idempotency-Key' => 'short'])->assertStatus(400);
    auth()->logout();
    $this->postJson('/_p04/payments', ['amount' => '1'], ['Idempotency-Key' => 'key-0003-abcdef'])->assertStatus(401);
    expect(Cache::get('p04-http-count'))->toBe(0);
});

test('keys are scoped per user: another user\'s identical key does not replay', function () {
    $headers = ['Idempotency-Key' => 'key-0004-abcdef'];
    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '1'], $headers)->assertCreated();
    $this->actingAs(User::factory()->create())->postJson('/_p04/payments', ['amount' => '1'], $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');
    expect(Cache::get('p04-http-count'))->toBe(2);
});

test('a server error is not stored, so the client can retry', function () {
    $headers = ['Idempotency-Key' => 'key-0005-abcdef'];
    $this->actingAs($this->user)->postJson('/_p04/fails', [], $headers)->assertStatus(500);

    expect(IdempotencyKey::query()->count())->toBe(0);
});

test('a request still in progress gets 409 with Retry-After; an abandoned one can be retried', function () {
    $headers = ['Idempotency-Key' => 'key-0006-abcdef'];
    $request = Request::create('/_p04/payments', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['amount' => '1']));
    app(IdempotencyStore::class)->begin('http:'.User::class.':'.$this->user->id.':POST _p04/payments', 'key-0006-abcdef', RequireIdempotencyKey::requestHash($request));

    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '1'], $headers)
        ->assertStatus(409)->assertHeader('Retry-After', '5');

    Carbon::setTestNow(now()->addSeconds(301));
    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '1'], $headers)->assertCreated();
});

test('safe methods pass through without a key', function () {
    Route::middleware('idempotent')->get('/_p04/list', fn () => 'ok');
    $this->actingAs($this->user)->get('/_p04/list')->assertOk();
});

test('the unique (scope, key) index stops a second concurrent first request', function () {
    $store = app(IdempotencyStore::class);
    $store->begin('s', 'k-12345678', str_repeat('a', 64));

    expect(fn () => DB::table('idempotency_keys')->insert([
        'id' => (string) str()->ulid(), 'scope' => 's', 'idempotency_key' => 'k-12345678', 'request_hash' => str_repeat('a', 64),
        'status' => 'processing', 'expires_at' => now()->addDay(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('a queued job with the same key runs once (RunOnce job middleware)', function () {
    CountsRuns::dispatch('job-1');
    CountsRuns::dispatch('job-1');
    CountsRuns::dispatch('job-2');

    expect(Cache::get('p04-runs-job-1'))->toBe(1)
        ->and(Cache::get('p04-runs-job-2'))->toBe(1)
        ->and(IdempotencyKey::query()->where('status', IdempotencyStatus::Completed->value)->count())->toBe(2);
});

test('the once() helper for webhooks returns the first result and rejects a changed payload', function () {
    $store = app(IdempotencyStore::class);
    $calls = 0;
    $work = function () use (&$calls) {
        $calls++;

        return ['credited' => '25.00'];
    };

    expect($store->once('webhook:provider', 'evt-1', hash('sha256', 'payload-a'), $work))->toBe(['credited' => '25.00'])
        ->and($store->once('webhook:provider', 'evt-1', hash('sha256', 'payload-a'), $work))->toBe(['credited' => '25.00'])
        ->and($calls)->toBe(1)
        ->and(fn () => $store->once('webhook:provider', 'evt-1', hash('sha256', 'payload-b'), $work))->toThrow(IdempotencyConflict::class);
});

test('a failed run releases the key so it can be retried', function () {
    $store = app(IdempotencyStore::class);

    expect(fn () => $store->once('webhook:provider', 'evt-2', hash('sha256', 'p'), fn () => throw new RuntimeException('x')))->toThrow(RuntimeException::class)
        ->and($store->once('webhook:provider', 'evt-2', hash('sha256', 'p'), fn () => 'ok'))->toBe('ok');
});

test('stored responses are encrypted at rest and expired keys are prunable', function () {
    $this->actingAs($this->user)->postJson('/_p04/payments', ['amount' => '7.00'], ['Idempotency-Key' => 'key-0007-abcdef']);

    $raw = DB::table('idempotency_keys')->value('response_body');
    expect($raw)->not->toContain('7.00');

    Carbon::setTestNow(now()->addHours(25));
    expect((new IdempotencyKey)->prunable()->count())->toBe(1);
});

test('a different query string with the same key is a different request (409)', function () {
    $headers = ['Idempotency-Key' => 'key-0008-abcdef'];
    $this->actingAs($this->user)->postJson('/_p04/payments?invoice=A', ['amount' => '1'], $headers)->assertCreated();

    $this->actingAs($this->user)->postJson('/_p04/payments?invoice=B', ['amount' => '1'], $headers)->assertStatus(409);
    expect(Cache::get('p04-http-count'))->toBe(1);
});

test('throttled, forbidden and unauthorised answers are not stored, so a retry is evaluated again', function (int $status) {
    Route::middleware('idempotent')->post('/_p04/status', fn () => response('no', (int) request('status')));
    $headers = ['Idempotency-Key' => 'key-0009-abcdef'];

    $this->actingAs($this->user)->postJson('/_p04/status', ['status' => $status], $headers)->assertStatus($status);
    expect(IdempotencyKey::query()->count())->toBe(0);
})->with([401, 403, 409, 423, 429]);

test('a replay keeps the Location header', function () {
    Route::middleware('idempotent')->post('/_p04/created', fn () => response()->json(['id' => 1], 201, ['Location' => '/things/1']));
    $headers = ['Idempotency-Key' => 'key-0010-abcdef'];

    $this->actingAs($this->user)->postJson('/_p04/created', [], $headers);
    $this->actingAs($this->user)->postJson('/_p04/created', [], $headers)
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertHeader('Location', '/things/1');
});

test('an attempt whose key was taken over after the timeout cannot overwrite the new owner', function () {
    $store = app(IdempotencyStore::class);
    $first = $store->begin('s', 'k-takeover', str_repeat('a', 64));
    Carbon::setTestNow(now()->addSeconds(301));
    $second = $store->begin('s', 'k-takeover', str_repeat('a', 64));

    expect($second->outcome)->toBe(Outcome::Acquired)
        ->and(fn () => $store->complete($first->record, 200, [], '"late"'))->toThrow(IdempotencyConflict::class);
});

test('a job released by inner middleware is not marked done, so the retry still runs', function () {
    $job = new CountsRuns('job-released');
    $job->setJob(new SyncJob(app(), '{}', 'sync', 'default'));

    (new RunOnce)->handle($job, fn ($j) => $j->job->release(10));

    expect(IdempotencyKey::query()->count())->toBe(0);
});

test('a very long scope still fits the column and stays unique (security re-verification R-1)', function () {
    $store = app(IdempotencyStore::class);
    $a = 'http:'.str_repeat('App\\Very\\Long\\Namespace\\', 10).'User:1:POST '.str_repeat('segment/', 20).'a';
    $b = substr($a, 0, -1).'b';

    expect($store->begin($a, 'k-long-0001', str_repeat('c', 64))->outcome)->toBe(Outcome::Acquired)
        ->and($store->begin($b, 'k-long-0001', str_repeat('c', 64))->outcome)->toBe(Outcome::Acquired)
        ->and($store->begin($a, 'k-long-0001', str_repeat('c', 64))->outcome)->toBe(Outcome::InProgress)
        ->and(strlen(IdempotencyStore::fitScope($a)))->toBe(191);
});
