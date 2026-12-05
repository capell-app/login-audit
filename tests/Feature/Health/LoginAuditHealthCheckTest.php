<?php

declare(strict_types=1);

use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\LoginAudit\Health\LoginAuditHealthCheck;
use Capell\LoginAudit\Tests\Fixtures\Autoload\LoginAuditPlainUser;
use Capell\Tests\Support\Concerns\UsesIsolatedMigrationDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Schema;

// The missing-storage scenario drops the configured login-audit table before running diagnostics.
uses(UsesIsolatedMigrationDatabase::class);

it('reports a compatible capell api version', function (): void {
    expect(LoginAuditHealthCheck::compatibleCapellApiVersion())->toBe('^1.0');
});

it('runs real diagnostics returning check results', function (): void {
    $results = LoginAuditHealthCheck::runDiagnostics();

    expect($results)->toHaveCount(6)
        ->and($results->every(static fn (mixed $result): bool => $result instanceof DoctorCheckResultData))->toBeTrue();
});

it('passes when the table, listeners, and activity alias are present', function (): void {
    $results = LoginAuditHealthCheck::runDiagnostics();

    expect(LoginAuditHealthCheck::passed())->toBeTrue()
        ->and($results->every(static fn (DoctorCheckResultData $result): bool => $result->passed))->toBeTrue();
});

it('fails the storage table check when the login audit table is missing', function (): void {
    $tableName = config('login-audit.table_name', 'login_audit');

    Schema::drop($tableName);

    $check = new LoginAuditHealthCheck;

    expect($check->hasStorageTable())->toBeFalse()
        ->and($check->storageTableCheck()->passed)->toBeFalse()
        ->and(LoginAuditHealthCheck::passed())->toBeFalse();
});

it('fails the event listeners check when a listener is unconfigured', function (): void {
    config()->set('login-audit.listeners.login');

    $check = new LoginAuditHealthCheck;

    expect($check->missingListenerKeys())->toContain('login')
        ->and($check->eventListenersCheck()->passed)->toBeFalse()
        ->and(LoginAuditHealthCheck::passed())->toBeFalse();
});

it('fails the capture configuration check when vendor capture is not mapped to login audit', function (): void {
    config()->set('authentication-log.listeners', []);

    $check = new LoginAuditHealthCheck;

    expect($check->hasCaptureConfiguration())->toBeFalse()
        ->and($check->captureConfigurationCheck()->passed)->toBeFalse()
        ->and(LoginAuditHealthCheck::passed())->toBeFalse();
});

it('fails the middleware alias check when the frontend activity alias is missing', function (): void {
    resolve(Router::class)->getMiddleware();

    $reflection = new ReflectionObject(resolve(Router::class));
    $property = $reflection->getProperty('middleware');

    $middleware = $property->getValue(resolve(Router::class));
    unset($middleware['frontend.activity']);
    $property->setValue(resolve(Router::class), $middleware);

    $check = new LoginAuditHealthCheck;

    expect($check->hasActivityMiddlewareAlias())->toBeFalse()
        ->and($check->activityMiddlewareAliasCheck()->passed)->toBeFalse()
        ->and(LoginAuditHealthCheck::passed())->toBeFalse();
});

it('warns when the configured user model cannot record authentication events', function (): void {
    config()->set('auth.providers.users.model', stdClass::class);

    $result = LoginAuditHealthCheck::runDiagnostics()->firstWhere('id', 'login.audit.user.model');

    expect($result?->passed)->toBeFalse()
        ->and($result?->isWarning())->toBeTrue()
        ->and($result?->remediation)->toContain('auth.providers.users.model');
});

it('accepts an Eloquent user model that does not carry the upstream trait', function (): void {
    config()->set('auth.providers.users.model', LoginAuditPlainUser::class);

    $result = LoginAuditHealthCheck::runDiagnostics()->firstWhere('id', 'login.audit.user.model');

    expect($result?->passed)->toBeTrue();
});

it('keeps the configured retention default at ninety days before settings are available', function (): void {
    $defaults = require dirname(__DIR__, 3) . '/config/login-audit.php';

    expect($defaults['purge'])->toBe(90);
});
