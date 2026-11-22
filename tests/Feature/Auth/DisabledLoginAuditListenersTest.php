<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\LoginAudit\Listeners\FailedLoginListener;
use Capell\LoginAudit\Listeners\LoginListener;
use Capell\LoginAudit\Listeners\LogoutListener;
use Capell\LoginAudit\Listeners\OtherDeviceLogoutListener;
use Capell\LoginAudit\Listeners\UnknownAccountFailedLoginListener;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;

/*
 * The harness shadows config/login-audit.php with the vendor config, so the
 * listener map is wired explicitly, as a real application boot does.
 */
beforeEach(function (): void {
    $config = require __DIR__ . '/../../../config/login-audit.php';
    config()->set('authentication-log.listeners', $config['listeners']);
    config()->set('authentication-log.notifications.new-device.enabled', false);
    config()->set('authentication-log.notifications.new-device.location', false);
    config()->set('authentication-log.notifications.failed-login.enabled', false);
    config()->set('authentication-log.notifications.failed-login.location', false);

    app()->register(LaravelAuthenticationLogServiceProvider::class);

    app()->instance('request', Request::create('/login', 'POST', server: [
        'REMOTE_ADDR' => '198.51.100.21',
        'HTTP_USER_AGENT' => 'Capell Disabled Audit/1.0',
    ]));
});

it('registers the unknown-account listener once through the package provider', function (): void {
    $listeners = Event::getRawListeners()[Failed::class] ?? [];
    $matches = 0;

    foreach (is_array($listeners) ? $listeners : [] as $listener) {
        $matches += $listener === UnknownAccountFailedLoginListener::class ? 1 : 0;
    }

    expect($matches)->toBe(1);
});

it('names Capell listeners for every authentication event in the package config', function (): void {
    $config = require __DIR__ . '/../../../config/login-audit.php';

    expect($config['listeners'])->toBe([
        'login' => LoginListener::class,
        'failed' => FailedLoginListener::class,
        'logout' => LogoutListener::class,
        'other-device-logout' => OtherDeviceLogoutListener::class,
    ]);
});

it('records no login, failed login or unknown-account attempt while Login Audit is disabled, and records each once after re-enable', function (): void {
    $user = User::factory()->create();
    $dispatch = static function () use ($user): void {
        Event::dispatch(new Login('web', $user, false));
        Event::dispatch(new Failed('web', $user, ['email' => $user->email]));
        Event::dispatch(new Failed('web', null, ['email' => 'nobody@example.test']));
    };

    CapellCore::markPackageDisabled(LoginAuditServiceProvider::$packageName);
    $dispatch();

    expect(LoginAudit::query()->count())->toBe(0);

    CapellCore::markPackageInstalled(LoginAuditServiceProvider::$packageName);
    $dispatch();

    expect(LoginAudit::query()->where('login_successful', true)->count())->toBe(1)
        ->and(LoginAudit::query()->where('login_successful', false)->whereNotNull('authenticatable_id')->count())->toBe(1)
        ->and(LoginAudit::query()->whereNull('authenticatable_id')->whereNotNull('identifier_hash')->count())->toBe(1);
});

it('leaves open sessions untouched on logout while Login Audit is disabled, and closes them once after re-enable', function (): void {
    $user = User::factory()->create();
    Event::dispatch(new Login('web', $user, false));
    $audit = LoginAudit::query()->sole();

    CapellCore::markPackageDisabled(LoginAuditServiceProvider::$packageName);
    Event::dispatch(new OtherDeviceLogout('web', $user));
    Event::dispatch(new Logout('web', $user));

    expect($audit->refresh()->logout_at)->toBeNull()
        ->and(LoginAudit::query()->count())->toBe(1);

    CapellCore::markPackageInstalled(LoginAuditServiceProvider::$packageName);
    Event::dispatch(new Logout('web', $user));

    expect($audit->refresh()->logout_at)->not->toBeNull()
        ->and(LoginAudit::query()->count())->toBe(1);
});
