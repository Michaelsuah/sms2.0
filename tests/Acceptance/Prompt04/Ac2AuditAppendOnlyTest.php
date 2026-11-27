<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser as User;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditEventsTable;
use App\Support\Audit\AuditImmutableException;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use App\Support\Logging\Redactor;
use App\Support\Tenancy\TenantKey;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// AC2: the audit logger is append-only, proven by tests (AUD-01, §18.1, §18.2, §18.5).

uses(RefreshDatabase::class);

function auditOne(): AuditEvent
{
    $event = app(AuditLogger::class)->record(
        'role.changed',
        AuditSubject::of('user', '42'),
        before: ['role' => 'teacher', 'phone' => '+231770000000', 'mfa_secret' => 'JBSWY3DP'],
        after: ['role' => 'principal', 'nested' => ['date_of_birth' => '2010-01-01', 'password' => 'x', 'access_token' => 't']],
        reason: 'Promoted by the board',
    );
    assert($event instanceof AuditEvent);

    return $event;
}

// Audit snapshots keep personal values, because §18.5 requires "full correction history with previous and new
// values"; secrets and the encrypted §18.5 fields are masked (ADR 0005 A7, security review S-4, Q-096).
test('record() stores every required field with redaction applied', function () {
    $user = User::factory()->create(['name' => 'Ama Kollie']);
    $this->actingAs($user);

    $stored = AuditEvent::query()->findOrFail(auditOne()->id);

    expect($stored->id)->toHaveLength(26)
        ->and($stored->occurred_at->getTimezone()->getName())->toBe('UTC')
        ->and($stored->actor_type)->toBe('user')
        ->and($stored->actor_id)->toBe((string) $user->id)
        ->and($stored->actor_display)->toBe('Ama Kollie')
        ->and($stored->domain)->toBe('platform')
        ->and($stored->action)->toBe('role.changed')
        ->and($stored->subject_type)->toBe('user')
        ->and($stored->subject_id)->toBe('42')
        ->and($stored->before)->toEqual(['role' => 'teacher', 'phone' => '+231770000000', 'mfa_secret' => Redactor::MASK])
        ->and($stored->after)->toEqual(['role' => 'principal', 'nested' => ['date_of_birth' => '2010-01-01', 'password' => Redactor::MASK, 'access_token' => Redactor::MASK]])
        ->and($stored->reason)->toBe('Promoted by the board')
        ->and($stored->request_id)->toHaveLength(26)
        ->and($stored->sensitive_read)->toBeFalse();
});

test('recordRead() flags a sensitive read and hashes IP and user agent', function () {
    Route::get('/_p04/read', fn () => app(AuditLogger::class)->recordRead('payroll.viewed', AuditSubject::of('payslip', '7'))->id);

    $id = $this->withHeader('User-Agent', 'p04-agent')->get('/_p04/read')->assertOk()->getContent();
    $event = AuditEvent::query()->findOrFail($id);

    expect($event->sensitive_read)->toBeTrue()
        ->and($event->actor_type)->toBe('anonymous')
        ->and($event->ip_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($event->ip_hash)->not->toBe(hash('sha256', '127.0.0.1'))
        ->and($event->user_agent_hash)->toBe(hash_hmac('sha256', 'p04-agent', (string) config('app.key')));
});

test('a model update is refused', function () {
    $event = auditOne();
    $event->action = 'role.tampered';

    expect(fn () => $event->save())->toThrow(AuditImmutableException::class)
        ->and(fn () => $event->update(['reason' => 'x']))->toThrow(AuditImmutableException::class);
});

test('a model delete is refused', function () {
    $event = auditOne();

    expect(fn () => $event->delete())->toThrow(AuditImmutableException::class)
        ->and(fn () => $event->forceDelete())->toThrow(AuditImmutableException::class)
        ->and(AuditEvent::query()->count())->toBe(1);
});

test('bulk update, delete, upsert, increment and truncate through Eloquent are refused', function (Closure $operation) {
    auditOne();

    expect($operation)->toThrow(AuditImmutableException::class);
})->with([
    'update' => fn () => AuditEvent::query()->update(['action' => 'x.y']),
    'delete' => fn () => AuditEvent::query()->where('action', 'role.changed')->delete(),
    'upsert' => fn () => AuditEvent::query()->upsert([['id' => 'x']], ['id']),
    'increment' => fn () => AuditEvent::query()->increment('sensitive_read'),
    'truncate' => fn () => AuditEvent::truncate(),
]);

test('the database itself refuses UPDATE and DELETE on audit_events (triggers)', function () {
    auditOne();

    expect(fn () => DB::table('audit_events')->update(['action' => 'raw.update']))->toThrow(QueryException::class, 'append-only')
        ->and(fn () => DB::table('audit_events')->delete())->toThrow(QueryException::class, 'append-only')
        ->and(DB::table('audit_events')->value('action'))->toBe('role.changed');
});

test('a school-domain event without a resolved school fails closed', function () {
    expect(fn () => app(AuditLogger::class)->record('grade.changed', domain: AuditDomain::School))
        ->toThrow(LogicException::class, 'resolved school');
});

test('a platform event may reference the school it concerns', function () {
    $event = app(AuditLogger::class)->record('support.access_started', domain: AuditDomain::Platform, tenant: new TenantKey('demo1'));

    expect($event->tenant_key)->toBe('demo1');
});

test('no route updates or deletes audit events', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_contains(strtolower($route->uri()), 'audit'))
        ->filter(fn ($route) => array_intersect($route->methods(), ['PUT', 'PATCH', 'DELETE', 'POST']) !== []);

    expect($routes->all())->toBe([]);
});

test('audit retention is Category 2 and nothing is deleted until EV-01 is answered', function () {
    expect(config('alt.audit.retention'))->toBe(['category' => 2, 'delete_after_days' => null, 'gate' => 'EV-01']);
});

test('a migration rollback never drops the audit table (Category 2)', function () {
    expect(fn () => AuditEventsTable::drop('central'))->toThrow(LogicException::class, 'never dropped');
});

test('a model in an audit snapshot is turned into redacted data, not passed through', function () {
    $user = User::factory()->create(['name' => 'Ama Kollie', 'password' => 'secret-password']);
    $event = app(AuditLogger::class)->record('user.viewed', after: ['user' => $user->makeVisible('password')]);

    expect($event->after['user']['name'])->toBe('Ama Kollie')
        ->and($event->after['user']['password'])->toBe(Redactor::MASK);
});
