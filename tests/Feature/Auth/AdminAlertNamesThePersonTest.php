<?php

declare(strict_types=1);

use Capell\Admin\Actions\Notifications\ResolveAdminNotificationRecipientsAction;
use Capell\LoginAudit\Actions\SendLoginAuditAdminAlertAction;
use Capell\LoginAudit\Data\LoginAuditEventData;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Notifications\Notification;

uses(CreatesAdminUser::class);

it('tells an administrator whose sign-in it was and from which device', function (): void {
    // Catches: an alert that only holds a record number and a 64-character code, so nobody can tell whom to ask.
    $this->actingAsAdmin();
    $person = User::factory()->createOne(['name' => 'Greta Editor']);
    $log = LoginAudit::factory()->createOne([
        'authenticatable_type' => $person->getMorphClass(),
        'authenticatable_id' => $person->getKey(),
        'device_name' => 'Firefox on Windows',
    ]);
    $administrator = $this->authenticatedUser();
    $administrator->notifications()->delete();

    SendLoginAuditAdminAlertAction::run($log, 'new_device');

    $alerts = json_encode($administrator->notifications()->pluck('data'), JSON_THROW_ON_ERROR);

    expect($alerts)->toContain('Greta Editor')
        ->toContain('Firefox on Windows')
        ->not->toContain((string) $log->ip_address_hash);
});

it('writes the alert and the reasons in the language of the administrator', function (): void {
    $this->actingAsAdmin();
    $administrator = $this->authenticatedUser();
    $log = LoginAudit::factory()->createOne([
        'authenticatable_type' => $administrator->getMorphClass(),
        'authenticatable_id' => $administrator->getKey(),
        'is_suspicious' => true,
        'suspicious_reason' => json_encode([
            ['type' => 'multiple_failed_logins', 'count' => 5, 'window_minutes' => 60, 'message' => '5 fehlgeschlagene Anmeldeversuche in 60 Minuten'],
        ], JSON_THROW_ON_ERROR),
    ]);
    $administrator->notifications()->delete();

    // Somebody who uses the site in German causes the alert.
    app()->setLocale('de');
    SendLoginAuditAdminAlertAction::run($log, 'suspicious_login');

    expect(data_get($administrator->notifications()->value('data'), 'title'))
        ->toBe(__('capell-login-audit::settings.alert_suspicious_login_title', [], 'en'))
        ->and(app()->getLocale())->toBe('de');

    app()->setLocale('en');

    expect(LoginAuditEventData::fromRecord($log)->suspiciousFindings)->toBe(['5 failed login attempts in 60 minutes']);
});

it('alerts administrators without reading the accounts that hold no role', function (): void {
    $this->actingAsAdmin();
    $visitor = User::factory()->createOne();
    // Shield gives every new account a role of its own.
    $visitor->syncRoles([]);

    $read = [];
    User::retrieved(static function (User $user) use (&$read): void {
        $read[] = $user->getKey();
    });

    $recipients = ResolveAdminNotificationRecipientsAction::run(SendLoginAuditAdminAlertAction::NOTIFICATION_GROUP);

    expect(collect($recipients)->contains(fn ($person): bool => $person->is($this->authenticatedUser())))->toBeTrue()
        ->and($read)->not->toContain($visitor->getKey());
});

it('shows the name of a person as they typed it, and never as a link', function (): void {
    $this->actingAsAdmin();
    $typed = '<a href="https://evil.example/login">Session ended, sign in again</a>';
    $person = User::factory()->createOne(['name' => $typed]);
    $log = LoginAudit::factory()->createOne([
        'authenticatable_type' => $person->getMorphClass(),
        'authenticatable_id' => $person->getKey(),
        'device_name' => '<b>Firefox</b>',
    ]);
    $administrator = $this->authenticatedUser();
    $administrator->notifications()->delete();

    SendLoginAuditAdminAlertAction::run($log, 'new_device');

    $data = $administrator->notifications()->sole()->getAttribute('data');
    $body = data_get($data, 'body');
    $printed = Notification::make()->body(is_string($body) ? $body : null)->toEmbeddedHtml();

    expect($printed)->not->toContain('evil.example/login">')
        ->not->toContain('<b>Firefox')
        ->and(html_entity_decode($printed, ENT_QUOTES | ENT_HTML5))->toContain($typed);
});
