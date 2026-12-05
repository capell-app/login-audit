<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\RecordSuccessfulLoginAction;
use Capell\LoginAudit\Actions\ResolveLoginDeviceAction;
use Capell\LoginAudit\Actions\UpdateLastSeenForActorAction;
use Capell\LoginAudit\Http\Middleware\UserActivityMiddleware;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 15:39:00'));
});

/** @return array{User, LoginAudit, Request, CarbonImmutable} */
function loginAuditHeartbeatFixture(): array
{
    $now = CarbonImmutable::now();
    $user = User::factory()->create();
    $request = Request::create('/_heartbeat', 'POST', server: [
        'REMOTE_ADDR' => '198.51.100.23', 'HTTP_USER_AGENT' => 'Heartbeat browser',
    ]);
    $request->setUserResolver(fn (): User => $user);

    $audit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => '198.51.100.23', 'user_agent' => 'Heartbeat browser',
        'device_id' => ResolveLoginDeviceAction::run($request)->id,
        'login_successful' => true, 'logout_at' => null,
        'login_at' => $now->subMinutes(2), 'last_activity_at' => $now->subMinutes(2),
    ]);

    return [$user, $audit, $request, $now];
}

function loginAuditHeartbeatQueryFailure(int $code): QueryException
{
    $previous = new PDOException('Injected database failure');
    $previous->errorInfo = ['HY000', $code, 'Injected database failure'];

    return new QueryException('mysql', 'update login_audit set last_activity_at = ?', [], $previous);
}

it('preserves the HTTP response when a heartbeat update encounters transient contention', function (int $code): void {
    [$user, $audit] = loginAuditHeartbeatFixture();
    $failure = loginAuditHeartbeatQueryFailure($code);
    $attempted = false;
    DB::connection()->beforeExecuting(function (string $sql) use ($failure, &$attempted): void {
        if (str_starts_with(strtolower($sql), 'update ') && str_contains($sql, 'last_activity_at')) {
            $attempted = true;
            throw $failure;
        }
    });
    $log = Log::spy();
    Route::post('/_heartbeat', fn (): Response => response()->noContent())->middleware(UserActivityMiddleware::class);

    $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '198.51.100.23'])
        ->withHeader('User-Agent', 'Heartbeat browser')->post('/_heartbeat')->assertNoContent();

    expect($attempted)->toBeTrue()
        ->and($audit->refresh()->last_seen_at?->toDateTimeString())->toBe('2026-12-02 15:37:00');
    $log->shouldHaveReceived('debug')->once();
})->with([1020, 1213, 1205]);

it('propagates other heartbeat query failures', function (): void {
    [$user, , $request, $now] = loginAuditHeartbeatFixture();
    $failure = loginAuditHeartbeatQueryFailure(1064);
    DB::connection()->beforeExecuting(function (string $sql) use ($failure): void {
        if (str_starts_with(strtolower($sql), 'update ') && str_contains($sql, 'last_activity_at')) {
            throw $failure;
        }
    });

    expect(fn (): mixed => UpdateLastSeenForActorAction::run($user, $request, $now))->toThrow($failure);
});

it('does not swallow downstream request failures with a transient database code', function (): void {
    [$user, , $request] = loginAuditHeartbeatFixture();
    $failure = loginAuditHeartbeatQueryFailure(1020);

    expect(fn (): mixed => (new UserActivityMiddleware)->handle($request, function () use ($failure): never {
        throw $failure;
    }))->toThrow($failure);
});

it('does not overwrite a heartbeat advanced by a competing request inside the throttle window', function (): void {
    [$user, $audit, $request, $now] = loginAuditHeartbeatFixture();
    $advanced = $now->subSeconds(10);
    LoginAudit::retrieved(function (LoginAudit $loaded) use ($audit, $advanced): void {
        if ($loaded->is($audit)) {
            DB::table($loaded->getTable())->where('id', $loaded->getKey())->update([
                'last_seen_at' => $advanced, 'last_activity_at' => $advanced,
            ]);
        }
    });

    UpdateLastSeenForActorAction::run($user, $request, $now);

    expect($audit->fresh()?->last_seen_at?->toDateTimeString())->toBe($advanced->toDateTimeString())
        ->and($audit->fresh()?->last_activity_at?->toDateTimeString())->toBe($advanced->toDateTimeString());
});

it('defers heartbeats until commit and discards them on rollback', function (): void {
    [$user, $audit, $request, $now] = loginAuditHeartbeatFixture();
    DB::beginTransaction();
    UpdateLastSeenForActorAction::run($user, $request, $now);
    expect($audit->fresh()?->last_seen_at?->toDateTimeString())->toBe($now->subMinutes(2)->toDateTimeString());
    DB::rollBack();
    expect($audit->fresh()?->last_seen_at?->toDateTimeString())->toBe($now->subMinutes(2)->toDateTimeString());
    DB::transaction(fn (): mixed => UpdateLastSeenForActorAction::run($user, $request, $now));
    expect($audit->fresh()?->last_seen_at?->toDateTimeString())->toBe($now->toDateTimeString());
});

it('keeps restored sessions successful when their heartbeat update conflicts', function (): void {
    [$user, , $request] = loginAuditHeartbeatFixture();
    $failure = loginAuditHeartbeatQueryFailure(1020);
    DB::connection()->beforeExecuting(function (string $sql) use ($failure): void {
        if (str_starts_with(strtolower($sql), 'update ') && str_contains($sql, 'last_activity_at')) {
            throw $failure;
        }
    });

    expect(RecordSuccessfulLoginAction::run($user, $request))->toBeNull()
        ->and(LoginAudit::query()->count())->toBe(1);
});

it('does not swallow failures to create a new successful login record', function (): void {
    [$user, , $request] = loginAuditHeartbeatFixture();
    config()->set('authentication-log.prevent_session_restoration_logging', false);
    $failure = loginAuditHeartbeatQueryFailure(1020);
    DB::connection()->beforeExecuting(function (string $sql) use ($failure): void {
        if (str_starts_with(strtolower($sql), 'insert ') && str_contains($sql, (new LoginAudit)->getTable())) {
            throw $failure;
        }
    });

    expect(fn (): mixed => RecordSuccessfulLoginAction::run($user, $request))->toThrow($failure)
        ->and(LoginAudit::query()->count())->toBe(1);
});
