<?php

declare(strict_types=1);

use App\Modules\Identity\Auth\SchoolUserProvider;
use App\Modules\Identity\Http\Middleware\EnforceSession;
use App\Modules\Identity\Http\Middleware\EnsureDeviceAllowed;
use App\Modules\Identity\Http\Middleware\EnsureMfa;
use App\Modules\Identity\Http\Middleware\RequiresRecentAuth;
use App\Modules\Identity\Login\Authenticator;
use App\Modules\Identity\Models\CentralLoginEvent;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\LoginEvent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Passwords\PasswordResets;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Identity\RecordingMessenger;

// Prompt 06 §11, AC5 (TEN-03, TEN-06, §9.9, §18.1): school users authenticate only into their own school. A user of
// A never signs in with A's credentials against school B's code, and a session of school A never works for B.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Identities::school('isa');
    $this->b = Identities::school('isb');
    $this->userA = Identities::schoolUser($this->a, ['username' => 'skamara'], ['teacher' => null]);
});

test('A\'s credentials against B\'s school code are refused with the generic message, and B learns no account', function () {
    $result = Identities::attempt(AuthGuard::School, 'skamara', Identities::PASSWORD, $this->b->school_code);

    expect($result->errors()->first('form'))->toBe(Authenticator::GENERIC_FAILURE)
        ->and(Auth::guard('school')->check())->toBeFalse()
        ->and(Identities::in($this->b, fn () => LoginEvent::query()->pluck('user_id')->all()))->toBe([null])
        ->and(Identities::in($this->a, fn () => LoginEvent::query()->count()))->toBe(0);
});

test('the same username in two schools signs in only to the school named by the code', function () {
    $userB = Identities::schoolUser($this->b, ['username' => 'skamara', 'password' => 'school b passphrase'], ['teacher' => null]);

    Identities::attempt(AuthGuard::School, 'skamara', 'school b passphrase', $this->a->school_code)->assertHasErrors('form');
    Identities::attempt(AuthGuard::School, 'skamara', Identities::PASSWORD, $this->b->school_code)->assertHasErrors('form');

    Identities::attempt(AuthGuard::School, 'skamara', 'school b passphrase', $this->b->school_code)->assertHasNoErrors();
    expect(session(ResolveTenant::SESSION_KEY))->toBe($this->b->id)
        ->and(Auth::guard('school')->id())->toBe($userB->id);
});

test('a session of school A rebound to school B authenticates nobody, even when B holds a row with the same ID', function () {
    Identities::login($this->userA, $this->a);
    Identities::fresh();
    $this->get(route('school.home'))->assertOk();

    // B gets a user with exactly A's user ID (worst case for an ID-only lookup).
    $row = Identities::in($this->a, fn () => (array) DB::connection('tenant')->table('users')->where('id', $this->userA->id)->first());
    Identities::in($this->b, fn () => DB::connection('tenant')->table('users')->insert([...$row, 'opaque_ref' => (string) str()->ulid()]));

    session()->put(ResolveTenant::SESSION_KEY, $this->b->id);
    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));
    Identities::fresh();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));
});

test('the school user provider returns nothing when another school is resolved than the session\'s', function () {
    session()->put(ResolveTenant::SESSION_KEY, $this->a->id);
    $provider = new SchoolUserProvider(app(), app('hash'), 'staff');

    expect(Identities::in($this->b, fn () => $provider->retrieveById($this->userA->id)))->toBeNull()
        ->and(Identities::in($this->a, fn () => $provider->retrieveById($this->userA->id)))->toBeInstanceOf(SchoolUser::class);
});

test('signing in to school B discards everything of a school A session in the same browser', function () {
    Identities::login($this->userA, $this->a);
    $parentB = Identities::schoolUser($this->b, ['username' => 'pparent', 'user_type' => 'parent']);

    Identities::login($parentB, $this->b)->assertHasNoErrors();
    Identities::fresh();

    expect(session(ResolveTenant::SESSION_KEY))->toBe($this->b->id)
        ->and(session('alt.auth.school'))->toBeNull();
    $this->get(route('school.home'))->assertRedirect(route('school.login'));
    Identities::fresh();
    $this->get(route('parent.home'))->assertOk();
});

test('an administrator of school A cannot act on a user of school B by ID', function () {
    $adminA = Identities::schoolUser($this->a, [], ['school_administrator' => 10]);
    $userB = Identities::schoolUser($this->b, [], ['bursar' => null]);
    Identities::signedIn($adminA, $this->a);
    Identities::fresh();

    $this->post(route('school.identity.administer', ['user' => $userB->id, 'action' => 'suspend']), ['reason' => 'Cross-school attempt'])
        ->assertNotFound();
    expect(Identities::in($this->b, fn () => $userB->refresh()->status))->toBe('active');
});

test('a password reset with A\'s username and B\'s school code sends nothing', function () {
    $messages = RecordingMessenger::install();
    $this->withoutDefer();

    app(PasswordResets::class)->request(AuthGuard::School, $this->b->school_code, 'skamara');

    expect($messages->sent)->toBe([])
        ->and(Identities::in($this->a, fn () => DB::connection('tenant')->table('password_resets')->count()))->toBe(0);
});

test('the device registry names the school of the session and only an opaque user reference', function () {
    Identities::login($this->userA, $this->a);

    $device = Device::query()->sole();
    expect($device->tenant_id)->toBe($this->a->id)
        ->and($device->user_ref)->not->toBe($this->userA->id)
        ->and(CentralLoginEvent::query()->whereNotNull('user_id')->count())->toBe(0);
});

test('every identity control also runs on Livewire updates, after the school is resolved', function () {
    $persistent = app(PersistentMiddleware::class)->getPersistentMiddleware();

    expect($persistent)->toContain(ResolveTenant::class, EnforceSession::class, EnsureDeviceAllowed::class, EnsureMfa::class, RequiresRecentAuth::class);
});

// Prompt 06 finding F-1: Livewire runs persistent middleware as a pipeline that ends BEFORE the component action.
// ResolveTenant must keep the user's school resolved for the action (and only that school), then clear it when the
// request terminates.
test('on a Livewire update the school stays resolved for the action, only that school, until the request ends', function () {
    app()->instance(HandleRequests::class, new class extends HandleRequests
    {
        public function isLivewireRoute()
        {
            return true;
        }
    });
    $context = app(TenantContext::class);
    $middleware = app(ResolveTenant::class);
    $request = Request::create('/livewire/update', 'POST');
    $request->setLaravelSession(app('session')->driver());
    $request->setUserResolver(fn () => Tests\Fixtures\Tenancy\SchoolUser::of($this->a->id));

    $middleware->handle($request, fn () => response('pipeline done'));

    expect($context->tenantId())->toBe($this->a->id)
        ->and(SchoolUser::query()->whereKey($this->userA->id)->exists())->toBeTrue();

    // A separate session, so the older session-binding check passes and the NEW branch (a second school while one is
    // open in this request) is what refuses (code review C-6).
    $other = Request::create('/livewire/update', 'POST');
    $other->setLaravelSession(new Store('other', new ArraySessionHandler(10)));
    $other->setUserResolver(fn () => Tests\Fixtures\Tenancy\SchoolUser::of($this->b->id));
    expect(fn () => $middleware->handle($other, fn () => response('x')))->toThrow(HttpException::class);

    app()->terminate();
    expect($context->tenantId())->toBeNull()
        ->and(fn () => SchoolUser::query()->count())->toThrow(QueryException::class);
});

// Security review S-3: with the school already open in a Livewire update, the status gate of each route still applies.
test('on a Livewire update a Suspended school passes a subscription route but not a normal one in the same request', function () {
    app()->instance(HandleRequests::class, new class extends HandleRequests
    {
        public function isLivewireRoute()
        {
            return true;
        }
    });
    app(ChangeTenantStatus::class)($this->a, TenantStatus::Suspended, 'Unpaid subscription');
    $middleware = app(ResolveTenant::class);
    $make = function () {
        $request = Request::create('/livewire/update', 'POST');
        $request->setLaravelSession(app('session')->driver());
        $request->setUserResolver(fn () => Tests\Fixtures\Tenancy\SchoolUser::of($this->a->id));

        return $request;
    };

    $middleware->handle($make(), fn () => response('subscription ok'), 'subscription');

    expect(fn () => $middleware->handle($make(), fn () => response('normal'), 'required'))
        ->toThrow(TenantAccessDenied::class);

    app()->terminate();
});
