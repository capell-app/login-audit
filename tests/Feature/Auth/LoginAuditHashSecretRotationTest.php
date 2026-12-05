<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Capell\LoginAudit\Actions\BuildLoginAuditPrivacyExportAction;
use Capell\LoginAudit\Actions\EraseLoginAuditPrivacyDataAction;
use Capell\LoginAudit\Actions\UpdateLastSeenForActorAction;
use Capell\LoginAudit\Console\Commands\LoginAuditHashSecretsCommand;
use Capell\LoginAudit\Health\LoginAuditHealthCheck;
use Capell\LoginAudit\Listeners\LogoutListener;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Support\Hashing\LoginAuditHashSecrets;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\UsesIsolatedMigrationDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Rappasoft\LaravelAuthenticationLog\LaravelAuthenticationLogServiceProvider;

// The pre-upgrade scenario removes hash_key_id before asking the rotation command to inspect storage.
uses(UsesIsolatedMigrationDatabase::class);

const ROTATION_OLD_SECRET = 'login-audit-old-secret-exposed-in-a-transcript';
const ROTATION_NEW_SECRET = 'login-audit-new-secret-after-rotation';

beforeEach(function (): void {
    config()->set('login-audit.hash_secret', ROTATION_OLD_SECRET);
    config()->set('login-audit.previous_hash_secrets', []);
    config()->set('login-audit.purge', 90);
});

/**
 * @param  list<string>  $previous
 */
function rotateLoginAuditHashSecret(array $previous): void
{
    config()->set('login-audit.hash_secret', ROTATION_NEW_SECRET);
    config()->set('login-audit.previous_hash_secrets', $previous);
}

function bindRotationRequest(string $ipAddress, string $userAgent): Request
{
    $request = Request::create(
        uri: '/',
        method: Symfony\Component\HttpFoundation\Request::METHOD_POST,
        server: ['REMOTE_ADDR' => $ipAddress, 'HTTP_USER_AGENT' => $userAgent],
    );
    app()->instance('request', $request);

    return $request;
}

function actorlessAttemptUnderCurrentSecret(string $email): LoginAudit
{
    $audit = new LoginAudit;
    $audit->forceFill([
        'authenticatable_type' => null,
        'authenticatable_id' => null,
        'identifier_hash' => LoginAudit::identifierHash($email),
        'login_at' => CarbonImmutable::now()->subDays(10),
        'login_successful' => false,
    ])->save();

    return $audit;
}

it('writes new rows with the current secret and records its key identifier', function (): void {
    rotateLoginAuditHashSecret([ROTATION_OLD_SECRET]);

    $audit = LoginAudit::factory()->create(['ip_address' => '198.51.100.7', 'user_agent' => 'Rotation Browser/2.0']);

    expect($audit->ip_address_hash)->toBe(hash_hmac('sha256', '198.51.100.7', ROTATION_NEW_SECRET))
        ->and($audit->user_agent_hash)->toBe(hash_hmac('sha256', 'Rotation Browser/2.0', ROTATION_NEW_SECRET))
        ->and($audit->hash_key_id)->toBe(LoginAuditHashSecrets::keyId(ROTATION_NEW_SECRET))
        ->and(LoginAudit::ipAddressHashes('198.51.100.7'))->toBe([
            hash_hmac('sha256', '198.51.100.7', ROTATION_NEW_SECRET),
            hash_hmac('sha256', '198.51.100.7', ROTATION_OLD_SECRET),
        ]);
});

it('erases and exports an unknown-account attempt written under a listed previous secret', function (bool $listed): void {
    $subject = User::factory()->create(['email' => 'rotated.subject@example.test']);
    $oldAttempt = actorlessAttemptUnderCurrentSecret('Rotated.Subject@example.test ');

    rotateLoginAuditHashSecret($listed ? [ROTATION_OLD_SECRET] : []);

    $export = BuildLoginAuditPrivacyExportAction::run($subject);
    $erased = EraseLoginAuditPrivacyDataAction::run($subject);

    $exported = $export['login_audits'] ?? [];

    expect(is_array($exported) ? count($exported) : -1)->toBe($listed ? 1 : 0)
        ->and(json_encode($exported))->not->toContain('hash_key_id')
        ->and($erased)->toBe($listed ? 1 : 0)
        ->and(LoginAudit::query()->whereKey($oldAttempt->getKey())->exists())->toBe(! $listed);
})->with([
    'old secret listed as previous' => [true],
    'old secret not listed' => [false],
]);

it('accepts the old APP_KEY from APP_PREVIOUS_KEYS while the hash secret falls back to APP_KEY', function (): void {
    config()->set('login-audit.hash_secret');
    config()->set('app.key', 'base64:' . base64_encode(str_repeat('o', 32)));

    $subject = User::factory()->create(['email' => 'app.key.subject@example.test']);
    actorlessAttemptUnderCurrentSecret('app.key.subject@example.test');

    $oldAppKey = config('app.key');
    config()->set('app.key', 'base64:' . base64_encode(str_repeat('n', 32)));
    config()->set('app.previous_keys', [$oldAppKey]);

    expect(LoginAuditHashSecrets::usesAppKeyFallback())->toBeTrue()
        ->and(EraseLoginAuditPrivacyDataAction::run($subject))->toBe(1);
});

it('closes a pre-rotation session on logout when the old secret is listed as previous', function (bool $listed): void {
    config()->set('authentication-log.listeners.logout', LogoutListener::class);
    config()->set('authentication-log.notifications.new-device.enabled', false);

    app()->register(LaravelAuthenticationLogServiceProvider::class);

    $user = User::factory()->create();
    $session = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => '203.0.113.90',
        'user_agent' => 'Rotation Logout Browser/1.0',
        'device_id' => 'a-device-from-before-the-fingerprint-changed',
        'login_successful' => true,
        'logout_at' => null,
    ]);

    rotateLoginAuditHashSecret($listed ? [ROTATION_OLD_SECRET] : []);
    bindRotationRequest('203.0.113.90', 'Rotation Logout Browser/1.0');

    Event::dispatch(new Logout('web', $user));

    expect($session->refresh()->logout_at !== null)->toBe($listed)
        ->and(LoginAudit::query()->count())->toBe($listed ? 1 : 2);
})->with([
    'old secret listed as previous' => [true],
    'old secret not listed' => [false],
]);

it('keeps updating last-seen on a pre-rotation session when the old secret is listed', function (bool $listed): void {
    $user = User::factory()->create();
    $session = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'ip_address' => '192.0.2.15',
        'user_agent' => 'Rotation Activity Browser/1.0',
        'login_at' => CarbonImmutable::now()->subHours(2),
        'login_successful' => true,
        'logout_at' => null,
    ]);

    rotateLoginAuditHashSecret($listed ? [ROTATION_OLD_SECRET] : []);
    $request = bindRotationRequest('192.0.2.15', 'Rotation Activity Browser/1.0');

    $matched = UpdateLastSeenForActorAction::run($user, $request);

    expect($matched?->getKey())->toBe($listed ? $session->getKey() : null);
})->with([
    'old secret listed as previous' => [true],
    'old secret not listed' => [false],
]);

it('reports when a previous secret is still needed and when it can be removed', function (): void {
    $oldRow = LoginAudit::factory()->create(['login_at' => CarbonImmutable::parse('2026-11-01 09:00:00')]);
    rotateLoginAuditHashSecret([ROTATION_OLD_SECRET]);
    LoginAudit::factory()->create();

    $this->artisan(LoginAuditHashSecretsCommand::class)
        ->expectsOutputToContain('Rows written under a previous secret: 1')
        ->expectsOutputToContain('2027-01-30')
        ->assertSuccessful();
    expect((new LoginAuditHealthCheck)->hashSecretRotationCheck()->isWarning())->toBeTrue()
        ->and((new LoginAuditHealthCheck)->hashSecretRotationCheck()->passed)->toBeTrue();

    $oldRow->delete();

    $this->artisan(LoginAuditHashSecretsCommand::class)
        ->expectsOutputToContain('No retained row depends on a previous hash secret')
        ->doesntExpectOutputToContain(ROTATION_OLD_SECRET)
        ->doesntExpectOutputToContain(ROTATION_NEW_SECRET)
        ->assertSuccessful();
    expect((new LoginAuditHealthCheck)->hashSecretRotationCheck()->passed)->toBeFalse()
        ->and(LoginAuditHealthCheck::passed())->toBeTrue();
});

it('treats rows written before key identifiers were recorded as still depending on a previous secret', function (): void {
    $legacy = LoginAudit::factory()->create();
    LoginAudit::query()->whereKey($legacy->getKey())->update(['hash_key_id' => null]);
    rotateLoginAuditHashSecret([ROTATION_OLD_SECRET]);

    $this->artisan(LoginAuditHashSecretsCommand::class)
        ->expectsOutputToContain('secret unknown): 1')
        ->expectsOutputToContain('Keep the previous hash secrets')
        ->assertSuccessful();
});

it('parses comma-separated previous secrets and never treats the current secret as previous', function (): void {
    config()->set('login-audit.previous_hash_secrets', ' first-old , ,' . ROTATION_OLD_SECRET . ',second-old');

    expect(LoginAuditHashSecrets::previous())->toBe(['first-old', 'second-old']);
});

it('says there is nothing to remove when no previous secret is configured', function (): void {
    $this->artisan(LoginAuditHashSecretsCommand::class)
        ->expectsOutputToContain('No previous hash secret is configured')
        ->assertSuccessful();
    expect((new LoginAuditHealthCheck)->hashSecretRotationCheck()->outcome()->value)->toBe('passed');
});

it('warns that rotating APP_KEY rotates the hash secret while it falls back to APP_KEY', function (): void {
    config()->set('login-audit.hash_secret', '');

    $this->artisan(LoginAuditHashSecretsCommand::class)
        ->expectsOutputToContain('falls back to APP_KEY')
        ->assertSuccessful();
});

it('refuses to judge rotation before the key identifier column exists', function (): void {
    $model = new LoginAudit;
    Schema::table($model->getTable(), function (Blueprint $table): void {
        $table->dropIndex(TableName::namedIndex('login_audit', 'login_audit_hash_key_id_index'));
        $table->dropColumn('hash_key_id');
    });
    rotateLoginAuditHashSecret([ROTATION_OLD_SECRET]);

    $this->artisan(LoginAuditHashSecretsCommand::class)
        ->expectsOutputToContain('no hash_key_id column')
        ->assertFailed();
});

it('reports a missing hash secret through Diagnostics instead of throwing', function (): void {
    config()->set('login-audit.hash_secret');
    config()->set('app.key');

    $result = (new LoginAuditHealthCheck)->hashSecretRotationCheck();

    expect($result->passed)->toBeFalse()
        ->and($result->isCriticalFailure())->toBeTrue()
        ->and(fn (): ?string => LoginAudit::identifierHash('someone@example.test'))->toThrow(UnexpectedValueException::class);
});

it('ignores a previous secrets value that is neither a list nor a string', function (): void {
    config()->set('login-audit.previous_hash_secrets', 42);

    expect(LoginAuditHashSecrets::previous())->toBe([]);
});
