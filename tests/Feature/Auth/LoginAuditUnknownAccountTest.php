<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\BuildLoginAuditPrivacyExportAction;
use Capell\LoginAudit\Actions\EraseLoginAuditPrivacyDataAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Rappasoft\LaravelAuthenticationLog\Commands\PurgeAuthenticationLogCommand;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;

beforeEach(function (): void {
    RateLimiter::clear('login-audit:unknown-account:' . LoginAudit::ipAddressHash('203.0.113.9'));
    RateLimiter::clear('login-audit:unknown-account:' . LoginAudit::ipAddressHash('203.0.113.10'));
    app()->register(LaravelAuthenticationLogServiceProvider::class);
    config()->set('authentication-log.notifications.failed-login.enabled', false);
    config()->set('authentication-log.notifications.failed-login.location', false);

    app()->instance('request', Request::create(
        uri: '/login',
        method: 'POST',
        server: ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0.6778.85 Safari/537.36'],
    ));
});

it('records a failed attempt on an unknown account as an actorless row holding only a keyed hash', function (): void {
    Event::dispatch(new Failed('web', null, ['email' => 'Stranger@Example.com ', 'password' => 'secret-guess']));

    $audit = LoginAudit::query()->sole();
    $stored = json_encode($audit->getAttributes());

    expect($audit->authenticatable_id)->toBeNull()
        ->and($audit->authenticatable_type)->toBeNull()
        ->and($audit->login_successful)->toBeFalse()
        ->and($audit->identifier_hash)->toBe(LoginAudit::identifierHash('stranger@example.com'))
        ->and($audit->ip_address_hash)->toBe(LoginAudit::ipAddressHash('203.0.113.9'))
        ->and($stored)->not->toContain('stranger')->not->toContain('secret-guess');
});

it('ignores unknown-account failures that carry no identifier and failures for known accounts', function (): void {
    $user = User::factory()->create();

    Event::dispatch(new Failed('web', null, ['password' => 'x']));
    Event::dispatch(new Failed('web', $user, ['email' => $user->email]));

    expect(LoginAudit::query()->whereNull('authenticatable_id')->count())->toBe(0);
});

it('purges actorless rows with the same retention as actor rows', function (): void {
    config()->set('authentication-log.purge', 90);
    Event::dispatch(new Failed('web', null, ['email' => 'old@example.com']));
    LoginAudit::query()->update(['login_at' => now()->subDays(91)]);
    Event::dispatch(new Failed('web', null, ['email' => 'new@example.com']));

    Artisan::registerCommand(new PurgeAuthenticationLogCommand);
    Artisan::call('authentication-log:purge');

    expect(LoginAudit::query()->sole()->identifier_hash)->toBe(LoginAudit::identifierHash('new@example.com'));
});

it('exports and erases actorless rows that match the subject email', function (): void {
    $subject = User::factory()->create(['email' => 'subject@example.com']);
    Event::dispatch(new Failed('web', null, ['email' => 'SUBJECT@example.com']));
    Event::dispatch(new Failed('web', null, ['email' => 'other@example.com']));

    $export = BuildLoginAuditPrivacyExportAction::run($subject);

    expect($export['login_audits'])->toHaveCount(1)
        ->and(json_encode($export))->not->toContain('identifier_hash')
        ->and(EraseLoginAuditPrivacyDataAction::run($subject))->toBe(1)
        ->and(LoginAudit::query()->sole()->identifier_hash)->toBe(LoginAudit::identifierHash('other@example.com'));
});

it('limits unknown-account rows written per IP address and keeps recording other addresses', function (): void {
    config()->set('login-audit.unknown_account_rate_limit', ['max_attempts' => 3, 'decay_seconds' => 60]);

    foreach (range(1, 5) as $attempt) {
        Event::dispatch(new Failed('web', null, ['email' => "guess{$attempt}@example.com"]));
    }

    expect(LoginAudit::query()->count())->toBe(3);

    app()->instance('request', Request::create(
        uri: '/login',
        method: 'POST',
        server: ['REMOTE_ADDR' => '203.0.113.10', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0.6778.85 Safari/537.36'],
    ));
    Event::dispatch(new Failed('web', null, ['email' => 'elsewhere@example.com']));

    expect(LoginAudit::query()->count())->toBe(4)
        ->and(LoginAudit::query()->where('ip_address_hash', LoginAudit::ipAddressHash('203.0.113.10'))->count())->toBe(1);
});

it('records unknown-account attempts again once the rate limit window has passed', function (): void {
    config()->set('login-audit.unknown_account_rate_limit', ['max_attempts' => 1, 'decay_seconds' => 60]);

    Event::dispatch(new Failed('web', null, ['email' => 'first@example.com']));
    Event::dispatch(new Failed('web', null, ['email' => 'second@example.com']));
    expect(LoginAudit::query()->count())->toBe(1);

    $this->travel(61)->seconds();
    Event::dispatch(new Failed('web', null, ['email' => 'third@example.com']));

    expect(LoginAudit::query()->count())->toBe(2);
});
