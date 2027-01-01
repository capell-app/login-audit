<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\ProcessCreatedLoginAuditAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function (): void {
    app()->register(LaravelAuthenticationLogServiceProvider::class);
});

function bindLoginAuditAuthEventRequest(string $ipAddress, string $userAgent): void
{
    app()->instance('request', Request::create(
        uri: '/login',
        method: Symfony\Component\HttpFoundation\Request::METHOD_POST,
        server: [
            'REMOTE_ADDR' => $ipAddress,
            'HTTP_USER_AGENT' => $userAgent,
        ],
    ));
}

it('records successful login audit rows from real Laravel login events', function (): void {
    config()->set('authentication-log.notifications.new-device.enabled', false);
    config()->set('authentication-log.notifications.new-device.location', false);

    $user = User::factory()->create();
    bindLoginAuditAuthEventRequest('198.51.100.44', 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0.6778.85 Safari/537.36 private-token');

    Event::dispatch(new Login('web', $user, false));

    $audit = LoginAudit::query()->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->authenticatable_type)->toBe($user->getMorphClass())
        ->and($audit?->authenticatable_id)->toBe($user->getKey())
        ->and($audit?->ip_address_hash)->toBe(LoginAudit::ipAddressHash('198.51.100.44'))
        ->and($audit?->user_agent)->toBe('Chrome 131; Windows; desktop')
        ->and($audit?->login_successful)->toBeTrue()
        ->and($audit?->login_at)->not->toBeNull();
});

it('records failed login audit rows from real Laravel failed events', function (): void {
    config()->set('authentication-log.notifications.failed-login.enabled', false);
    config()->set('authentication-log.notifications.failed-login.location', false);

    $user = User::factory()->create();
    bindLoginAuditAuthEventRequest('203.0.113.77', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.7) Firefox/132.0 private-token');

    Event::dispatch(new Failed('web', $user, ['email' => $user->email]));

    $audit = LoginAudit::query()->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->authenticatable_type)->toBe($user->getMorphClass())
        ->and($audit?->authenticatable_id)->toBe($user->getKey())
        ->and($audit?->ip_address_hash)->toBe(LoginAudit::ipAddressHash('203.0.113.77'))
        ->and($audit?->user_agent)->toBe('Firefox 132; macOS; desktop')
        ->and($audit?->login_successful)->toBeFalse()
        ->and($audit?->login_at)->not->toBeNull();
});

it('records failed attempts for identifiers that do not match a user without an actor or the raw identifier', function (): void {
    bindLoginAuditAuthEventRequest('203.0.113.78', 'Unknown account browser');

    Event::dispatch(new Failed('web', null, ['email' => 'unknown@example.test']));

    $audit = LoginAudit::query()->sole();

    expect($audit->authenticatable_id)->toBeNull()
        ->and($audit->identifier_hash)->toBe(LoginAudit::identifierHash('unknown@example.test'))
        ->and(json_encode($audit->getAttributes()))->not->toContain('unknown@example.test');
});

it('lets a person sign in when the message about their new device cannot be sent', function (): void {
    // Catches: a mail server that refuses turning a sign-in into an error page.
    Exceptions::fake();
    $processor = Mockery::mock(new ProcessCreatedLoginAuditAction);
    $processor->shouldReceive('handle')->andThrow(new TransportException('The mail server refused the message.'));
    app()->instance(ProcessCreatedLoginAuditAction::class, $processor);

    $user = User::factory()->create();
    bindLoginAuditAuthEventRequest('198.51.100.45', 'New device browser');

    Event::dispatch(new Login('web', $user, false));

    expect(LoginAudit::query()->where('login_successful', true)->count())->toBe(1);
    Exceptions::assertReported(TransportException::class);
});

it('lets a person sign in or see a wrong password when the attempt cannot be recorded', function (): void {
    // Catches: a failing audit table standing between people and their accounts.
    Exceptions::fake();
    LoginAudit::creating(static function (): void {
        throw new RuntimeException('The audit row cannot be written.');
    });

    $user = User::factory()->create();
    bindLoginAuditAuthEventRequest('198.51.100.46', 'Any browser');

    Event::dispatch(new Login('web', $user, false));
    Event::dispatch(new Failed('web', $user, ['email' => $user->email]));
    Event::dispatch(new Failed('web', null, ['email' => 'unknown@example.test']));

    expect(LoginAudit::query()->count())->toBe(0);
    Exceptions::assertReported(RuntimeException::class);
});
