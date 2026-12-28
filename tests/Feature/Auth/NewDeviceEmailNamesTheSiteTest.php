<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Notifications\NewDeviceNotification;
use Capell\LoginAudit\Tests\Fixtures\Autoload\LoginAuditPlainUser;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Mail\Transport\ArrayTransport;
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
    $person->notifyNow(new NewDeviceNotification($loginAudit), ['mail']);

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

    expect($email->getSubject())->toBe('Your Alpha account logged in from a new device.')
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

it('keeps the application name for someone who works on no site', function (): void {
    $person = LoginAuditPlainUser::query()->create(['name' => 'Plain User', 'email' => 'plain@example.test', 'password' => 'secret']);

    expect(newDeviceEmailTo($person)->getSubject())->toBe('Your Laravel account logged in from a new device.');
});
