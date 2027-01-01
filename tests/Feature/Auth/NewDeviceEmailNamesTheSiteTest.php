<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Notifications\FailedLoginNotification;
use Capell\LoginAudit\Notifications\NewDeviceNotification;
use Capell\LoginAudit\Notifications\SuspiciousActivityNotification;
use Capell\LoginAudit\Tests\Fixtures\Autoload\LoginAuditPlainUser;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

beforeEach(function (): void {
    app()->register(LaravelAuthenticationLogServiceProvider::class);
    config([
        'app.name' => 'Laravel',
        'app.url' => 'http://main-site.example.test',
        'mail.default' => 'array',
        'mail.from' => ['address' => 'hello@example.test', 'name' => 'Example sender'],
        'queue.default' => 'sync',
    ]);
});

/** Sends the email about a new device for real and returns what arrives. */
function newDeviceEmailTo(User|LoginAuditPlainUser $person, string $browser = 'Example browser'): Email
{
    $loginAudit = new LoginAudit;
    $loginAudit->forceFill(['login_at' => now(), 'login_successful' => true, 'user_agent' => $browser]);

    return signInEmailTo($person, new NewDeviceNotification($loginAudit));
}

/** Sends an email about a sign-in for real and returns what arrives. */
function signInEmailTo(User|LoginAuditPlainUser $person, Notification $notification): Email
{
    $person->notifyNow($notification, ['mail']);

    $transport = Mail::mailer('array')->getSymfonyTransport();
    throw_unless($transport instanceof ArrayTransport, RuntimeException::class, 'Emails are not kept in memory.');
    $sent = $transport->messages()->last();
    $email = $sent instanceof SentMessage ? $sent->getOriginalMessage() : null;
    throw_unless($email instanceof Email, RuntimeException::class, 'No email arrived.');

    return $email;
}

function siteAt(string $name, string $domain): Site
{
    $site = Site::factory()->createOne(['name' => $name]);
    SiteDomain::query()->where('site_id', $site->getKey())->delete();
    SiteDomain::factory()->for($site)->createOne(['domain' => $domain, 'scheme' => 'https', 'path' => null, 'default' => true]);

    return $site;
}

function worksOn(User $person, Site $site): void
{
    DB::table('model_has_roles')->insert([
        'role_id' => Role::findOrCreate('editor', 'web')->getKey(),
        'model_type' => $person->getMorphClass(),
        'model_id' => $person->getKey(),
        'team_id' => $site->getKey(),
    ]);
}

it('names the site the person works on and leads to its address, wherever they signed in', function (): void {
    siteAt('Main site', 'main-site.example.test');
    $site = siteAt('Alpha', 'alpha.example.test');
    $person = User::factory()->createOne(['email' => 'sam@example.test']);
    worksOn($person, $site);

    $email = newDeviceEmailTo($person);
    $html = (string) preg_replace('/<(style|title).*?<\/\1>/s', '', (string) $email->getHtmlBody());

    expect($email->getSubject())->toContain('Alpha')->not->toContain('Laravel')
        ->and($html)->toContain('href="https://alpha.example.test"')->toContain('sam@example.test')->toContain('Example browser')
        ->and((string) $email->getTextBody())->toContain('Alpha');

    foreach ([$html, (string) $email->getTextBody()] as $part) {
        expect($part)->not->toContain('Laravel')->not->toContain('main-site.example.test')->not->toContain('Main site');
    }
});

it('shows what a browser calls itself as plain text', function (): void {
    $person = User::factory()->createOne();
    worksOn($person, siteAt('Alpha', 'alpha.example.test'));

    expect((string) newDeviceEmailTo($person, '[Click here](https://elsewhere.example.test)')->getHtmlBody())
        ->not->toContain('href="https://elsewhere.example.test"');
});

// Outcome: the subject of the email names the application when there is no site to name.
it('keeps the application name for someone who works on no site', function (): void {
    $person = LoginAuditPlainUser::query()->create(['name' => 'Plain User', 'email' => 'plain@example.test', 'password' => 'secret']);

    expect(newDeviceEmailTo($person)->getSubject())->toContain('Laravel');
});

it('shows what a browser calls itself as plain text to someone who works on no site', function (): void {
    $person = LoginAuditPlainUser::query()->create(['name' => 'Plain User', 'email' => 'plain@example.test', 'password' => 'secret']);

    expect((string) newDeviceEmailTo($person, '[Click here](https://elsewhere.example.test)')->getHtmlBody())
        ->not->toContain('href="https://elsewhere.example.test"');
});

it('shows what a browser calls itself as plain text after a failed sign-in', function (): void {
    $person = User::factory()->createOne();
    $loginAudit = new LoginAudit;
    $loginAudit->forceFill(['login_at' => now(), 'login_successful' => false, 'user_agent' => '[Click here](https://elsewhere.example.test)']);

    expect((string) signInEmailTo($person, new FailedLoginNotification($loginAudit))->getHtmlBody())
        ->toContain('Click here')->not->toContain('href="https://elsewhere.example.test"');
});

it('shows what a browser calls itself as plain text when a sign-in looks suspicious', function (): void {
    $person = User::factory()->createOne();
    $loginAudit = new LoginAudit;
    $loginAudit->forceFill(['login_at' => now(), 'login_successful' => true, 'user_agent' => '[Click here](https://elsewhere.example.test)']);

    expect((string) signInEmailTo($person, new SuspiciousActivityNotification($loginAudit, []))->getHtmlBody())
        ->toContain('Click here')->not->toContain('href="https://elsewhere.example.test"');
});

it('writes to a person in German when that is the language of the message', function (): void {
    // Catches: a security email in English for people who use the admin in German, with an address line that is always empty.
    App::setLocale('de');
    $person = User::factory()->createOne();
    worksOn($person, siteAt('Alpha', 'alpha.example.test'));

    $email = newDeviceEmailTo($person);

    expect($email->getSubject())->toContain('Alpha')->not->toContain('logged in')
        ->and((string) $email->getTextBody())->not->toContain('If this was you')->not->toContain('Address')->not->toContain('IP-Adresse');
});
