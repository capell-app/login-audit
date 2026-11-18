<?php

declare(strict_types=1);

use Capell\LoginAudit\Listeners\LogoutListener;
use Capell\LoginAudit\Listeners\OtherDeviceLogoutListener;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;

/*
 * The package's own config/login-audit.php names these hash-aware listeners,
 * but AbstractTestCase::getDefaultPackages() registers the *vendor* rappasoft
 * config under the `login-audit` key, which shadows it — so the harness wires
 * the stock vendor listeners no matter what the package config says. Wire them
 * here explicitly, exactly as a real application boot does, or these tests
 * would silently exercise the vendor listeners instead.
 */
beforeEach(function (): void {
    config()->set('authentication-log.listeners.logout', LogoutListener::class);
    config()->set('authentication-log.listeners.other-device-logout', OtherDeviceLogoutListener::class);
    config()->set('authentication-log.notifications.new-device.enabled', false);
    config()->set('authentication-log.notifications.new-device.location', false);

    app()->register(LaravelAuthenticationLogServiceProvider::class);
});

function bindLoginAuditLogoutRequest(string $ipAddress, string $userAgent): void
{
    app()->instance('request', Request::create(
        uri: '/logout',
        method: Symfony\Component\HttpFoundation\Request::METHOD_POST,
        server: [
            'REMOTE_ADDR' => $ipAddress,
            'HTTP_USER_AGENT' => $userAgent,
        ],
    ));
}

it('names the hash-aware listeners in the package config', function (): void {
    $config = require __DIR__ . '/../../../config/login-audit.php';

    expect($config['listeners']['logout'])->toBe(LogoutListener::class)
        ->and($config['listeners']['other-device-logout'])->toBe(OtherDeviceLogoutListener::class);
});

it('runs against a schema with no plaintext ip_address column', function (): void {
    $model = new LoginAudit;
    $schema = Schema::connection($model->getConnectionName());
    $table = $model->getTable();

    expect($schema->hasColumn($table, 'ip_address'))->toBeFalse()
        ->and($schema->hasColumn($table, 'ip_address_hash'))->toBeTrue();
});

it('closes the matching audit row on logout without touching the dropped ip_address column', function (): void {
    $user = User::factory()->create();
    bindLoginAuditLogoutRequest('198.51.100.44', 'Capell Auth Browser/1.0');

    Event::dispatch(new Login('web', $user, false));

    $audit = LoginAudit::query()->sole();
    expect($audit->logout_at)->toBeNull();

    Event::dispatch(new Logout('web', $user));

    $audit->refresh();

    expect(LoginAudit::query()->count())->toBe(1)
        ->and($audit->logout_at)->not->toBeNull()
        ->and($audit->last_activity_at)->not->toBeNull();
});

it('records a hash-carrying audit row when logout arrives with no prior login row', function (): void {
    $user = User::factory()->create();
    bindLoginAuditLogoutRequest('203.0.113.77', 'Capell Logout Browser/1.0');

    Event::dispatch(new Logout('web', $user));

    $audit = LoginAudit::query()->sole();

    expect($audit->authenticatable_type)->toBe($user->getMorphClass())
        ->and($audit->authenticatable_id)->toBe($user->getKey())
        ->and($audit->ip_address_hash)->toBe(LoginAudit::ipAddressHash('203.0.113.77'))
        ->and($audit->user_agent_hash)->toBe(LoginAudit::userAgentHash('Capell Logout Browser/1.0'))
        ->and($audit->logout_at)->not->toBeNull();
});

it('closes every other open session on other-device logout, sparing the current device', function (): void {
    $user = User::factory()->create();

    bindLoginAuditLogoutRequest('198.51.100.44', 'Capell Other Device/1.0');
    Event::dispatch(new Login('web', $user, false));

    bindLoginAuditLogoutRequest('198.51.100.44', 'Capell Current Device/1.0');
    Event::dispatch(new Login('web', $user, false));

    Event::dispatch(new OtherDeviceLogout('web', $user));

    $closed = LoginAudit::query()->where('user_agent_hash', LoginAudit::userAgentHash('Capell Other Device/1.0'))->sole();
    $current = LoginAudit::query()->where('user_agent_hash', LoginAudit::userAgentHash('Capell Current Device/1.0'))->sole();

    expect($closed->logout_at)->not->toBeNull()
        ->and($closed->cleared_by_user)->toBeTrue()
        ->and($current->logout_at)->toBeNull()
        ->and($current->cleared_by_user)->toBeFalse();
});
