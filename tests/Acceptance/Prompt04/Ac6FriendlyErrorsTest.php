<?php

declare(strict_types=1);

use App\Support\Errors\ErrorReferences;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

// AC6: friendly errors with reference IDs; no internals leak (SEC-08, SEC-09, §18.5, §30.3).

beforeEach(function () {
    Route::get('/_p04/boom', fn () => throw new RuntimeException('SQLSTATE[42S02] secret_table at /var/www/html/app/Secret.php'));
    Route::get('/api/_p04/boom', fn () => throw new RuntimeException('SQLSTATE[42S02] secret_table at /var/www/html/app/Secret.php'));
    Route::get('/api/_p04/missing', fn () => abort(404));
    Route::get('/_p04/abort500', fn () => abort(500));
    Route::get('/api/_p04/abort503', fn () => abort(503));
    Route::post('/api/_p04/validate', fn () => request()->validate(['amount' => 'required']));

    $this->logged = [];
    Event::listen(MessageLogged::class, fn (MessageLogged $e) => $this->logged[] = $e);
});

function assertNoInternals(string $body): void
{
    expect($body)->not->toContain('SQLSTATE')
        ->and($body)->not->toContain('secret_table')
        ->and($body)->not->toContain('/var/www/html')
        ->and($body)->not->toContain('RuntimeException')
        ->and($body)->not->toContain('Stack trace')
        ->and($body)->not->toContain('#0 ');
}

test('with APP_DEBUG=false the page is friendly, shows a reference, and the log has the same reference', function () {
    config(['app.debug' => false]);

    $response = $this->get('/_p04/boom')->assertStatus(500)->assertSee('Something went wrong')->assertSee('Reference number');
    preg_match('/ERR-[2-9A-HJKMNP-Z]{10}/', (string) $response->getContent(), $match);

    expect($match)->toHaveCount(1)
        ->and(ErrorReferences::isValid($match[0]))->toBeTrue();
    assertNoInternals((string) $response->getContent());

    $entry = collect($this->logged)->first(fn (MessageLogged $e) => $e->level === 'error');
    expect($entry)->not->toBeNull()
        ->and($entry->context['error_reference'])->toBe($match[0])
        ->and($entry->context['request_id'])->toBe($response->headers->get('X-Request-Id'))
        ->and($entry->message)->toContain('secret_table');

});

test('JSON APIs return problem+json with a reference and no internals, even with debug on', function () {
    config(['app.debug' => true]);

    $response = $this->getJson('/api/_p04/boom')
        ->assertStatus(500)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('title', 'Something went wrong')
        ->assertJsonMissingPath('exception')
        ->assertJsonMissingPath('trace')
        ->assertJsonMissingPath('file');

    expect(ErrorReferences::isValid((string) $response->json('reference')))->toBeTrue()
        ->and($response->json('request_id'))->toBe($response->headers->get('X-Request-Id'));
    assertNoInternals((string) $response->getContent());
});

test('client errors in APIs are problem+json too', function () {
    $this->getJson('/api/_p04/missing')->assertStatus(404)->assertHeader('Content-Type', 'application/problem+json')->assertJsonPath('title', 'Not found');
    $this->postJson('/api/_p04/validate', [])->assertStatus(422)->assertJsonPath('errors.amount.0', 'The amount field is required.');
});

test('every response carries a server-generated request ID; a client value is ignored', function () {
    $response = $this->withHeader('X-Request-Id', 'injected<script>')->get('/up');

    expect($response->headers->get('X-Request-Id'))->toMatch('/^[0-9A-HJKMNP-TV-Z]{26}$/');
});

test('friendly pages exist for the common errors', function (string $code) {
    expect(view()->exists("errors.{$code}"))->toBeTrue();
})->with(['403', '404', '419', '429', '500', '503']);

test('the 404 page is plain language', function () {
    config(['app.debug' => false]);

    $this->get('/_p04/does-not-exist')->assertNotFound()->assertSee('Page not found');
});

test('abort(500) shows a reference that is in the log (code review B2)', function () {
    config(['app.debug' => false]);

    $response = $this->get('/_p04/abort500')->assertStatus(500)->assertSee('Reference number');
    preg_match('/ERR-[2-9A-HJKMNP-Z]{10}/', (string) $response->getContent(), $match);

    expect($match)->toHaveCount(1)
        ->and(collect($this->logged)->contains(fn (MessageLogged $e) => ($e->context['error_reference'] ?? null) === $match[0]))->toBeTrue();
});

test('an API 503 gives a reference only because it is logged too (code review B2)', function () {
    $response = $this->getJson('/api/_p04/abort503')->assertStatus(503)->assertJsonPath('title', 'Temporarily unavailable');
    $reference = (string) $response->json('reference');

    expect(ErrorReferences::isValid($reference))->toBeTrue()
        ->and(collect($this->logged)->contains(fn (MessageLogged $e) => ($e->context['error_reference'] ?? null) === $reference))->toBeTrue();
});

test('client errors are not logged and carry no reference', function () {
    $this->getJson('/api/_p04/missing')->assertStatus(404)->assertJsonMissingPath('reference');

    expect(collect($this->logged)->filter(fn (MessageLogged $e) => isset($e->context['error_reference']))->all())->toBe([]);
});
