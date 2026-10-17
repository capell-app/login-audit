<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\UpdateLastSeenForActorAction;
use Capell\LoginAudit\Http\Middleware\AdminActivityMiddleware;
use Capell\LoginAudit\Http\Middleware\UserActivityMiddleware;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Migrations\SettingsMigrator;

function loginAuditActivityRequest(string $path, User $user, string $ipAddress, string $userAgent): Request
{
    $request = Request::create(
        uri: $path,
        method: Symfony\Component\HttpFoundation\Request::METHOD_GET,
        server: [
            'REMOTE_ADDR' => $ipAddress,
            'HTTP_USER_AGENT' => $userAgent,
        ],
    );

    $request->setUserResolver(fn (): User => $user);

    return $request;
}

function loginAuditActivityTimestamp(?DateTimeInterface $timestamp): ?string
{
    return $timestamp?->format('Y-m-d H:i:s');
}

beforeEach(function (): void {
    seedLoginAuditActivitySetting('track_user_ip_addresses', true);
});

it('preserves the downstream response and request through activity middleware', function (AdminActivityMiddleware|UserActivityMiddleware $middleware): void {
    $request = Request::create('/account/profile');
    $expected = new Response('profile response', 202, ['X-Profile' => 'ready']);
    $handled = null;

    $response = $middleware->handle($request, function (Request $received) use ($expected, &$handled): Response {
        $handled = $received;

        return $expected;
    });

    expect(capell_test_instance($response, Response::class))->toBe($expected)
        ->and(capell_test_instance($response, Response::class)->getStatusCode())->toBe(202)
        ->and(capell_test_instance($response, Response::class)->getContent())->toBe('profile response')
        ->and(capell_test_instance($response, Response::class)->headers->get('X-Profile'))->toBe('ready')
        ->and($handled)->toBe($request);
})->with([new AdminActivityMiddleware, new UserActivityMiddleware]);

it('indexes hashed actor activity lookup columns', function (): void {
    $tableName = (new LoginAudit)->getTable();

    expect(Schema::hasColumn($tableName, 'ip_address_hash'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'user_agent_hash'))->toBeTrue()
        ->and(Schema::hasColumn($tableName, 'ip_address'))->toBeFalse()
        ->and(Schema::hasIndex($tableName, 'login_audit_activity_lookup_hash_index'))->toBeTrue();
});

it('updates matching admin activity for the authenticated actor ip path and user agent', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    $adminUser = User::factory()->create();
    $otherUser = User::factory()->create();

    $ipAddress = '198.51.100.23';
    $userAgent = 'Capell Admin Browser/1.0';
    $matchingAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $adminUser->getMorphClass(),
        'authenticatable_id' => $adminUser->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHour(),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    $wrongIpAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $adminUser->getMorphClass(),
        'authenticatable_id' => $adminUser->getKey(),
        'ip_address' => '203.0.113.88',
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHour(),
    ]);

    $wrongActorAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $otherUser->getMorphClass(),
        'authenticatable_id' => $otherUser->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHour(),
    ]);

    $futureLoginAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $adminUser->getMorphClass(),
        'authenticatable_id' => $adminUser->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->addMinute(),
    ]);

    $wrongIpAuditLastSeenAt = loginAuditActivityTimestamp($wrongIpAudit->refresh()->last_seen_at);
    $wrongActorAuditLastSeenAt = loginAuditActivityTimestamp($wrongActorAudit->refresh()->last_seen_at);
    $futureLoginAuditLastSeenAt = loginAuditActivityTimestamp($futureLoginAudit->refresh()->last_seen_at);

    $this->actingAs($adminUser);

    $request = loginAuditActivityRequest(
        path: '/admin/login-audit/login-audits?from=dashboard',
        user: $adminUser,
        ipAddress: $ipAddress,
        userAgent: $userAgent,
    );

    $response = (new AdminActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    expect(capell_test_instance($response, Response::class)->getContent())->toBe('next:admin/login-audit/login-audits')
        ->and($matchingAudit->refresh()->ip_address_hash)->toBe(LoginAudit::ipAddressHash($ipAddress))
        ->and($matchingAudit->refresh()->user_agent_hash)->toBe(LoginAudit::userAgentHash($userAgent))
        ->and(loginAuditActivityTimestamp($matchingAudit->refresh()->last_seen_at))->toBe($trackedAt->toDateTimeString())
        ->and(loginAuditActivityTimestamp($wrongIpAudit->refresh()->last_seen_at))->toBe($wrongIpAuditLastSeenAt)
        ->and(loginAuditActivityTimestamp($wrongActorAudit->refresh()->last_seen_at))->toBe($wrongActorAuditLastSeenAt)
        ->and(loginAuditActivityTimestamp($futureLoginAudit->refresh()->last_seen_at))->toBe($futureLoginAuditLastSeenAt);
});

it('throttles repeated admin activity writes for the same session', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    seedLoginAuditActivitySetting('track_admin_activity', true);
    seedLoginAuditActivitySetting('activity_update_grace_seconds', 60);

    $adminUser = User::factory()->create();
    $audit = LoginAudit::factory()->create([
        'authenticatable_type' => $adminUser->getMorphClass(),
        'authenticatable_id' => $adminUser->getKey(),
        'ip_address' => '198.51.100.23',
        'user_agent' => 'Capell Admin Browser/1.0',
        'login_at' => $trackedAt->subHour(),
        'login_successful' => true,
        'logout_at' => null,
    ]);
    $audit->forceFill(['last_seen_at' => $trackedAt->subSeconds(30)])->save();

    $this->actingAs($adminUser);

    $request = loginAuditActivityRequest(
        path: '/admin/login-audit/login-audits',
        user: $adminUser,
        ipAddress: '198.51.100.23',
        userAgent: 'Capell Admin Browser/1.0',
    );

    (new AdminActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    expect(loginAuditActivityTimestamp($audit->refresh()->last_seen_at))->toBe($trackedAt->subSeconds(30)->toDateTimeString());
});

it('caches the resolved activity audit id per initialized session', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    seedLoginAuditActivitySetting('activity_update_grace_seconds', 60);

    $user = User::factory()->create();
    $audit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => '198.51.100.23',
        'user_agent' => 'Capell Admin Browser/1.0',
        'login_at' => $trackedAt->subHour(),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    $request = loginAuditActivityRequest(
        path: '/admin/login-audit/login-audits',
        user: $user,
        ipAddress: '198.51.100.23',
        userAgent: 'Capell Admin Browser/1.0',
    );
    $session = app('session.store');
    $session->start();
    $request->setLaravelSession($session);

    UpdateLastSeenForActorAction::run($user, $request, $trackedAt);

    $audit->forceFill([
        'last_seen_at' => $trackedAt->subSeconds(30),
        'last_activity_at' => $trackedAt->subSeconds(30),
    ])->save();

    DB::flushQueryLog();
    DB::enableQueryLog();

    UpdateLastSeenForActorAction::run($user, $request, $trackedAt->addSeconds(10));

    $queries = collect(DB::getQueryLog())
        ->pluck('query')
        ->implode(' ');

    DB::disableQueryLog();

    expect(loginAuditActivityTimestamp($audit->refresh()->last_seen_at))->toBe($trackedAt->subSeconds(30)->toDateTimeString())
        ->and($queries)->not()->toContain('authenticatable_type')
        ->and($queries)->not()->toContain('ip_address_hash')
        ->and($queries)->not()->toContain('user_agent_hash');
});

it('skips admin activity writes when admin tracking is disabled', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    seedLoginAuditActivitySetting('track_admin_activity', false);

    $adminUser = User::factory()->create();
    $audit = LoginAudit::factory()->create([
        'authenticatable_type' => $adminUser->getMorphClass(),
        'authenticatable_id' => $adminUser->getKey(),
        'ip_address' => '198.51.100.23',
        'user_agent' => 'Capell Admin Browser/1.0',
        'login_at' => $trackedAt->subHour(),
    ]);
    $lastSeenAt = loginAuditActivityTimestamp($audit->refresh()->last_seen_at);

    $this->actingAs($adminUser);

    $request = loginAuditActivityRequest(
        path: '/admin/login-audit/login-audits',
        user: $adminUser,
        ipAddress: '198.51.100.23',
        userAgent: 'Capell Admin Browser/1.0',
    );

    (new AdminActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    expect(loginAuditActivityTimestamp($audit->refresh()->last_seen_at))->toBe($lastSeenAt);
});

it('skips admin activity for unauthenticated requests', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    $adminUser = User::factory()->create();
    $audit = LoginAudit::factory()->create([
        'authenticatable_type' => $adminUser->getMorphClass(),
        'authenticatable_id' => $adminUser->getKey(),
        'ip_address' => '198.51.100.23',
        'user_agent' => 'Capell Admin Browser/1.0',
        'login_at' => $trackedAt->subHour(),
    ]);
    $lastSeenAt = loginAuditActivityTimestamp($audit->refresh()->last_seen_at);

    $request = Request::create(
        uri: '/admin/login-audit/login-audits',
        method: Symfony\Component\HttpFoundation\Request::METHOD_GET,
        server: [
            'REMOTE_ADDR' => '198.51.100.23',
            'HTTP_USER_AGENT' => 'Capell Admin Browser/1.0',
        ],
    );

    $response = (new AdminActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    expect(capell_test_instance($response, Response::class)->getContent())->toBe('next:admin/login-audit/login-audits')
        ->and(loginAuditActivityTimestamp($audit->refresh()->last_seen_at))->toBe($lastSeenAt);
});

it('updates an active user session without overwriting unrelated audit state', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    $user = User::factory()->create();
    $ipAddress = '203.0.113.45';
    $userAgent = 'Capell Frontend Browser/1.0';
    $loginAt = $trackedAt->subHours(3);
    $location = ['country' => 'United Kingdom', 'city' => 'London'];

    $matchingAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $loginAt,
        'logout_at' => null,
        'login_successful' => true,
        'cleared_by_user' => false,
        'location' => $location,
    ]);

    $wrongAgentAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => 'Another Browser/1.0',
        'login_at' => $loginAt,
    ]);
    $wrongAgentAuditLastSeenAt = loginAuditActivityTimestamp($wrongAgentAudit->refresh()->last_seen_at);

    $request = loginAuditActivityRequest(
        path: '/account/profile',
        user: $user,
        ipAddress: $ipAddress,
        userAgent: $userAgent,
    );

    $response = (new UserActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    $matchingAudit->refresh();

    expect(capell_test_instance($response, Response::class)->getContent())->toBe('next:account/profile')
        ->and(loginAuditActivityTimestamp($matchingAudit->last_seen_at))->toBe($trackedAt->toDateTimeString())
        ->and(loginAuditActivityTimestamp($matchingAudit->login_at))->toBe($loginAt->toDateTimeString())
        ->and($matchingAudit->logout_at)->toBeNull()
        ->and($matchingAudit->login_successful)->toBeTrue()
        ->and($matchingAudit->cleared_by_user)->toBeFalse()
        ->and($matchingAudit->location)->toBe($location)
        ->and(loginAuditActivityTimestamp($wrongAgentAudit->refresh()->last_seen_at))->toBe($wrongAgentAuditLastSeenAt);
});

it('updates only successful sessions that have not logged out', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    $user = User::factory()->create();
    $ipAddress = '203.0.113.45';
    $userAgent = 'Capell Frontend Browser/1.0';
    $auditAttributes = [
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
    ];

    $activeAudit = LoginAudit::factory()->create([
        ...$auditAttributes,
        'login_at' => $trackedAt->subHours(3),
        'login_successful' => true,
        'logout_at' => null,
    ]);
    $loggedOutAudit = LoginAudit::factory()->create([
        ...$auditAttributes,
        'login_at' => $trackedAt->subHours(2),
        'login_successful' => true,
        'logout_at' => $trackedAt->subHour(),
    ]);
    $failedAudit = LoginAudit::factory()->create([
        ...$auditAttributes,
        'login_at' => $trackedAt->subMinutes(30),
        'login_successful' => false,
        'logout_at' => null,
    ]);

    $loggedOutLastSeenAt = loginAuditActivityTimestamp($loggedOutAudit->refresh()->last_seen_at);
    $failedLastSeenAt = loginAuditActivityTimestamp($failedAudit->refresh()->last_seen_at);

    UpdateLastSeenForActorAction::run(
        $user,
        loginAuditActivityRequest('/account/profile', $user, $ipAddress, $userAgent),
        $trackedAt,
    );

    expect(loginAuditActivityTimestamp($activeAudit->refresh()->last_seen_at))->toBe($trackedAt->toDateTimeString())
        ->and(loginAuditActivityTimestamp($loggedOutAudit->refresh()->last_seen_at))->toBe($loggedOutLastSeenAt)
        ->and(loginAuditActivityTimestamp($failedAudit->refresh()->last_seen_at))->toBe($failedLastSeenAt);
});

it('invalidates a cached activity row after its session logs out', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    seedLoginAuditActivitySetting('activity_update_grace_seconds', 0);

    $user = User::factory()->create();
    $ipAddress = '203.0.113.45';
    $userAgent = 'Capell Frontend Browser/1.0';
    $audit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHour(),
        'login_successful' => true,
        'logout_at' => null,
    ]);
    $request = loginAuditActivityRequest('/account/profile', $user, $ipAddress, $userAgent);
    $session = app('session.store');
    $session->start();
    $request->setLaravelSession($session);

    UpdateLastSeenForActorAction::run($user, $request, $trackedAt);
    $audit->forceFill(['logout_at' => $trackedAt->addMinute()])->save();
    $loggedOutLastSeenAt = loginAuditActivityTimestamp($audit->refresh()->last_seen_at);

    $result = UpdateLastSeenForActorAction::run($user, $request, $trackedAt->addMinutes(2));

    expect($result)->toBeNull()
        ->and(loginAuditActivityTimestamp($audit->refresh()->last_seen_at))->toBe($loggedOutLastSeenAt);
});

it('stamps the most recent matching user session and ignores older and future rows', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    $user = User::factory()->create();
    $ipAddress = '203.0.113.45';
    $userAgent = 'Capell Frontend Browser/1.0';

    $olderAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHours(5),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    $latestAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHour(),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    $futureAudit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->addMinute(),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    $olderAuditLastSeenAt = loginAuditActivityTimestamp($olderAudit->refresh()->last_seen_at);
    $futureAuditLastSeenAt = loginAuditActivityTimestamp($futureAudit->refresh()->last_seen_at);

    $request = loginAuditActivityRequest(
        path: '/account/profile',
        user: $user,
        ipAddress: $ipAddress,
        userAgent: $userAgent,
    );

    (new UserActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    expect(loginAuditActivityTimestamp($latestAudit->refresh()->last_seen_at))->toBe($trackedAt->toDateTimeString())
        ->and(loginAuditActivityTimestamp($olderAudit->refresh()->last_seen_at))->toBe($olderAuditLastSeenAt)
        ->and(loginAuditActivityTimestamp($futureAudit->refresh()->last_seen_at))->toBe($futureAuditLastSeenAt);
});

it('prefers the latest matching user login time over insertion order', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    $user = User::factory()->create();
    $ipAddress = '203.0.113.45';
    $userAgent = 'Capell Frontend Browser/1.0';

    $newerSession = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHour(),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    $olderInsertedLater = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => $ipAddress,
        'user_agent' => $userAgent,
        'login_at' => $trackedAt->subHours(5),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    $olderInsertedLaterLastSeenAt = loginAuditActivityTimestamp($olderInsertedLater->refresh()->last_seen_at);

    $request = loginAuditActivityRequest(
        path: '/account/profile',
        user: $user,
        ipAddress: $ipAddress,
        userAgent: $userAgent,
    );

    (new UserActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    expect(loginAuditActivityTimestamp($newerSession->refresh()->last_seen_at))->toBe($trackedAt->toDateTimeString())
        ->and(loginAuditActivityTimestamp($olderInsertedLater->refresh()->last_seen_at))->toBe($olderInsertedLaterLastSeenAt);
});

it('skips user activity for guest requests', function (): void {
    $trackedAt = CarbonImmutable::parse('2026-05-07 10:00:00');
    $this->travelTo($trackedAt);

    $user = User::factory()->create();
    $audit = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => '203.0.113.45',
        'user_agent' => 'Capell Frontend Browser/1.0',
        'login_at' => $trackedAt->subHour(),
    ]);
    $lastSeenAt = loginAuditActivityTimestamp($audit->refresh()->last_seen_at);

    $request = Request::create(
        uri: '/account/profile',
        method: Symfony\Component\HttpFoundation\Request::METHOD_GET,
        server: [
            'REMOTE_ADDR' => '203.0.113.45',
            'HTTP_USER_AGENT' => 'Capell Frontend Browser/1.0',
        ],
    );

    $response = (new UserActivityMiddleware)->handle(
        $request,
        fn (Request $handledRequest): Response => new Response('next:' . $handledRequest->path()),
    );

    expect(capell_test_instance($response, Response::class)->getContent())->toBe('next:account/profile')
        ->and(loginAuditActivityTimestamp($audit->refresh()->last_seen_at))->toBe($lastSeenAt);
});

function seedLoginAuditActivitySetting(string $settingName, mixed $value): void
{
    /** @var SettingsMigrator $settingsMigrator */
    $settingsMigrator = resolve(SettingsMigrator::class);
    $settingKey = 'login_audit.' . $settingName;

    if ($settingsMigrator->exists($settingKey)) {
        $settingsMigrator->update($settingKey, fn (): mixed => $value);
    } else {
        $settingsMigrator->add($settingKey, $value);
    }

    app()->forgetInstance(LoginAuditSettings::class);
}
