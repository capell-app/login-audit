<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\LoginAudit\Actions\ResolveLoginDeviceAction;
use Capell\LoginAudit\Listeners\FailedLoginListener;
use Capell\LoginAudit\Listeners\LoginListener;
use Capell\LoginAudit\Listeners\LogoutListener;
use Capell\LoginAudit\Listeners\OtherDeviceLogoutListener;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Notifications\FailedLoginNotification;
use Capell\LoginAudit\Notifications\NewDeviceNotification;
use Capell\LoginAudit\Notifications\SuspiciousActivityNotification;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Capell\LoginAudit\Tests\Fixtures\Autoload\LoginAuditPlainUser;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;
use Rappasoft\LaravelAuthenticationLog\Listeners\FailedLoginListener as VendorFailedLoginListener;
use Rappasoft\LaravelAuthenticationLog\Listeners\LoginListener as VendorLoginListener;
use Rappasoft\LaravelAuthenticationLog\Listeners\LogoutListener as VendorLogoutListener;
use Rappasoft\LaravelAuthenticationLog\Listeners\OtherDeviceLogoutListener as VendorOtherDeviceLogoutListener;

/*
 * The upstream listeners are registered here exactly as an application that
 * never published a Login Audit listener map registers them: by their upstream
 * class names.
 */
beforeEach(function (): void {
    config()->set('authentication-log.listeners', [
        'login' => VendorLoginListener::class,
        'failed' => VendorFailedLoginListener::class,
        'logout' => VendorLogoutListener::class,
        'other-device-logout' => VendorOtherDeviceLogoutListener::class,
    ]);
    config()->set('login-audit.notifications', [
        'new-device' => ['enabled' => true, 'location' => false, 'template' => NewDeviceNotification::class],
        'failed-login' => ['enabled' => true, 'location' => false, 'template' => FailedLoginNotification::class],
        'suspicious-activity' => ['enabled' => true, 'template' => SuspiciousActivityNotification::class],
    ]);
    config()->set('login-audit.admin_alerts', ['new_devices' => false, 'failed_logins' => false, 'suspicious_logins' => false]);

    app()->register(LaravelAuthenticationLogServiceProvider::class);
    Cache::flush();
    Notification::fake();
});

/**
 * One browser request on the office network. Every computer there sends the
 * same address, the same frozen Chrome-on-Mac user agent and the same Accept
 * headers; only the device cookie tells them apart.
 */
function signInFromOfficeBrowser(?string $deviceCookie): void
{
    Cookie::flushQueuedCookies();

    $request = Request::create(
        uri: '/admin/login',
        method: 'POST',
        cookies: $deviceCookie === null ? [] : [ResolveLoginDeviceAction::cookieName() => $deviceCookie],
        server: [
            'REMOTE_ADDR' => '203.0.113.40',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36',
            'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9',
            'HTTP_ACCEPT_ENCODING' => 'gzip, deflate, br, zstd',
        ],
    );
    $request->setLaravelSession(app('session.store'));

    app()->instance('request', $request);
}

function issuedDeviceCookie(): ?string
{
    $cookie = Cookie::queued(ResolveLoginDeviceAction::cookieName());

    return $cookie?->getValue();
}

it('emails the account holder when a second computer signs in with the same browser on the same network', function (): void {
    $user = User::factory()->create(['created_at' => now()->subMonths(3)]);

    signInFromOfficeBrowser(deviceCookie: null);
    Event::dispatch(new Login('web', $user, false));
    $firstComputerCookie = issuedDeviceCookie();

    expect($firstComputerCookie)->toBeString();
    Notification::assertSentToTimes($user, NewDeviceNotification::class, 1);

    $this->travel(2)->days();
    signInFromOfficeBrowser(deviceCookie: $firstComputerCookie);
    Event::dispatch(new Login('web', $user, false));

    Notification::assertSentToTimes($user, NewDeviceNotification::class, 1);

    $this->travel(2)->hours();
    signInFromOfficeBrowser(deviceCookie: null);
    Event::dispatch(new Login('web', $user, false));

    $firstComputer = LoginAudit::query()->orderBy('id')->firstOrFail();
    $sameComputerAgain = LoginAudit::query()->orderBy('id')->skip(1)->firstOrFail();
    $secondComputer = LoginAudit::query()->orderBy('id')->skip(2)->firstOrFail();

    expect(LoginAudit::query()->count())->toBe(3)
        ->and($sameComputerAgain->device_id)->toBe($firstComputer->device_id)
        ->and($secondComputer->device_id)->not->toBe($firstComputer->device_id)
        ->and($secondComputer->ip_address_hash)->toBe($firstComputer->ip_address_hash)
        ->and($secondComputer->user_agent_hash)->toBe($firstComputer->user_agent_hash)
        // The cookie value itself is never stored, only a hash of it.
        ->and($firstComputer->device_id)->not->toBe($firstComputerCookie);

    Notification::assertSentToTimes($user, NewDeviceNotification::class, 2);
});

it('emails a failed attempt and the suspicious sign-in that follows it on the same browser', function (): void {
    $user = User::factory()->create(['created_at' => now()->subMonths(3)]);

    signInFromOfficeBrowser(deviceCookie: null);
    Event::dispatch(new Login('web', $user, false));
    $knownCookie = issuedDeviceCookie();
    Notification::assertSentToTimes($user, NewDeviceNotification::class, 1);

    $this->travel(1)->days();
    signInFromOfficeBrowser(deviceCookie: $knownCookie);
    Event::dispatch(new Failed('web', $user, ['email' => $user->email]));

    Notification::assertSentToTimes($user, FailedLoginNotification::class, 1);

    $this->travel(10)->minutes();
    signInFromOfficeBrowser(deviceCookie: $knownCookie);
    Event::dispatch(new Login('web', $user, false));

    expect(LoginAudit::query()->latest('id')->first()?->is_suspicious)->toBeTrue();
    Notification::assertSentToTimes($user, SuspiciousActivityNotification::class, 1);
    // A known browser is reported again when a failed attempt came from it first.
    Notification::assertSentToTimes($user, NewDeviceNotification::class, 2);
});

it('audits and emails a user model that carries no Login Audit code', function (): void {
    Relation::morphMap(['login_audit_plain_user' => LoginAuditPlainUser::class]);

    $user = LoginAuditPlainUser::query()->create([
        'name' => 'Plain User',
        'email' => 'plain@example.test',
        'password' => 'secret',
        'created_at' => now()->subMonths(3),
    ]);

    signInFromOfficeBrowser(deviceCookie: null);
    Event::dispatch(new Login('web', $user, false));

    expect(LoginAudit::query()->where('authenticatable_id', $user->getKey())->where('login_successful', true)->count())->toBe(1);

    Notification::assertSentTo(
        $user,
        NewDeviceNotification::class,
        static fn (NewDeviceNotification $notification, array $channels): bool => $channels === ['mail'],
    );
});

it('hands out the Capell listener wherever the upstream listener was registered, so a sign-in never reaches a table that was not installed', function (): void {
    expect(app(VendorLoginListener::class)::class)->toBe(LoginListener::class)
        ->and(app(VendorFailedLoginListener::class)::class)->toBe(FailedLoginListener::class)
        ->and(app(VendorLogoutListener::class)::class)->toBe(LogoutListener::class)
        ->and(app(VendorOtherDeviceLogoutListener::class)::class)->toBe(OtherDeviceLogoutListener::class);

    $user = User::factory()->create();
    CapellCore::markPackageDisabled(LoginAuditServiceProvider::$packageName);
    // An application where Login Audit's migrations never ran has no audit table.
    config()->set('authentication-log.table_name', 'login_audit_never_installed');

    try {
        signInFromOfficeBrowser(deviceCookie: null);
        Event::dispatch(new Login('web', $user, false));
        Event::dispatch(new Failed('web', $user, ['email' => $user->email]));
    } finally {
        CapellCore::markPackageInstalled(LoginAuditServiceProvider::$packageName);
    }

    Notification::assertNothingSent();
});

it('lets an enabled Login Audit whose audit table is missing sign people in, out and fail without an error', function (): void {
    $user = User::factory()->create(['created_at' => now()->subMonths(3)]);
    // Enabled, but its table was rolled back or its migrations never finished.
    config()->set('authentication-log.table_name', 'login_audit_rolled_back');

    signInFromOfficeBrowser(deviceCookie: null);
    Event::dispatch(new Login('web', $user, false));
    Event::dispatch(new Failed('web', $user, ['email' => $user->email]));
    Event::dispatch(new Failed('web', null, ['email' => 'nobody@example.test']));
    Event::dispatch(new Logout('web', $user));
    Event::dispatch(new OtherDeviceLogout('web', $user));

    Notification::assertNothingSent();
});
