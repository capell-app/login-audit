<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\ProcessCreatedLoginAuditAction;
use Capell\LoginAudit\Data\LoginAuditRecordIdentityData;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Tests\Fixtures\AfterCommitAuthenticationLog;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('processes every exact created audit identity only after its transaction commits', function (): void {
    $connectionName = 'login_audit_after_commit_test';
    configureLoginAuditAfterCommitConnection($connectionName);

    config()->set('login-audit.suspicious.enabled', true);
    config()->set('login-audit.suspicious.failed_login_threshold', 2);
    config()->set('login-audit.suspicious.failed_login_window_minutes', 60);
    config()->set('login-audit.admin_alerts.suspicious_logins', false);
    config()->set('login-audit.admin_alerts.failed_logins', false);

    $connection = DB::connection($connectionName);
    $connection->beginTransaction();

    try {
        $first = createAfterCommitAuthenticationLog($connectionName, 41);
        $second = createAfterCommitAuthenticationLog($connectionName, 41);

        expect(readAfterCommitAuthenticationLog($connectionName, $first)->is_suspicious)->toBeFalse()
            ->and(readAfterCommitAuthenticationLog($connectionName, $second)->is_suspicious)->toBeFalse();

        $connection->commit();

        expect(readAfterCommitAuthenticationLog($connectionName, $first)->is_suspicious)->toBeFalse()
            ->and(readAfterCommitAuthenticationLog($connectionName, $second)->is_suspicious)->toBeTrue();

        $connection->beginTransaction();
        $rolledBack = createAfterCommitAuthenticationLog($connectionName, 41);

        $connection->rollBack();

        expect(AfterCommitAuthenticationLog::query()->whereKey($rolledBack->getKey())->exists())->toBeFalse();
    } finally {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }

        DB::purge($connectionName);
    }
});

it('processes an actual LoginAudit model creation exactly once after commit', function (): void {
    $connectionName = 'login_audit_model_observer_test';
    configureLoginAuditAfterCommitConnection($connectionName);

    /** @var list<LoginAuditRecordIdentityData> $processed */
    $processed = [];
    $processor = Mockery::mock(new ProcessCreatedLoginAuditAction);
    $processor->shouldReceive('handle')
        ->once()
        ->andReturnUsing(function (LoginAuditRecordIdentityData $identity) use (&$processed): null {
            $processed[] = $identity;

            return null;
        });
    app()->instance(ProcessCreatedLoginAuditAction::class, $processor);

    $connection = DB::connection($connectionName);
    $connection->beginTransaction();

    try {
        $loginAudit = createActualLoginAudit($connectionName, 51);

        expect($processed)->toBe([]);

        $connection->commit();

        expect($processed)->toHaveCount(1)
            ->and($processed[0]->recordKey)->toBe($loginAudit->getKey())
            ->and($processed[0]->connectionName)->toBe($connectionName)
            ->and($processed[0]->tableName)->toBe('login_audit_after_commit');
    } finally {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }

        app()->forgetInstance(ProcessCreatedLoginAuditAction::class);
        DB::purge($connectionName);
    }
});

it('flags and alerts the exact fifth failed login without selecting a newer row', function (): void {
    config()->set('login-audit.suspicious.enabled', true);
    config()->set('login-audit.suspicious.failed_login_threshold', 5);
    config()->set('login-audit.suspicious.failed_login_window_minutes', 60);
    config()->set('login-audit.suspicious.check_unusual_times', false);
    config()->set('login-audit.admin_alerts.suspicious_logins', true);
    config()->set('login-audit.admin_alerts.failed_logins', true);
    config()->set('login-audit.admin_alerts.new_devices', false);

    $user = User::factory()->create();
    $recordedAt = CarbonImmutable::parse('2026-07-30 10:00:00', 'UTC');

    /** @var list<LoginAudit> $earlierAttempts */
    $earlierAttempts = [];

    foreach (range(1, 4) as $minutesBeforeThreshold) {
        $earlierAttempts[] = createLoginAuditWithoutEvents(
            authenticatableType: $user->getMorphClass(),
            authenticatableId: (int) $user->getKey(),
            loginAt: $recordedAt->subMinutes(5 - $minutesBeforeThreshold),
        );
    }

    $thresholdAttempt = createLoginAuditWithoutEvents(
        authenticatableType: $user->getMorphClass(),
        authenticatableId: (int) $user->getKey(),
        loginAt: $recordedAt,
    );
    $newerAttempt = createLoginAuditWithoutEvents(
        authenticatableType: $user->getMorphClass(),
        authenticatableId: (int) $user->getKey(),
        loginAt: $recordedAt->addSecond(),
    );

    $identity = LoginAuditRecordIdentityData::fromAuthenticationLog($thresholdAttempt);
    $processed = ProcessCreatedLoginAuditAction::run($identity);
    $reprocessed = ProcessCreatedLoginAuditAction::run($identity);

    $findings = json_decode((string) $thresholdAttempt->refresh()->suspicious_reason, true, flags: JSON_THROW_ON_ERROR);

    if (! is_array($findings) || ! is_array($findings[0] ?? null)) {
        throw new UnexpectedValueException('Expected the threshold attempt to contain a suspicious-login finding.');
    }

    $finding = $findings[0];

    expect($processed?->loginAudit->is($thresholdAttempt))->toBeTrue()
        ->and($processed?->alertType)->toBe('suspicious_login')
        ->and($reprocessed?->loginAudit->is($thresholdAttempt))->toBeTrue()
        ->and($reprocessed?->alertType)->toBeNull()
        ->and($thresholdAttempt->refresh()->is_suspicious)->toBeTrue()
        ->and($finding['type'] ?? null)->toBe('multiple_failed_logins')
        ->and($finding['count'] ?? null)->toBe(5)
        ->and($finding['window_minutes'] ?? null)->toBe(60)
        ->and(collect($earlierAttempts)->every(
            static fn (LoginAudit $loginAudit): bool => ! $loginAudit->refresh()->is_suspicious,
        ))->toBeTrue()
        ->and($newerAttempt->refresh()->is_suspicious)->toBeFalse();
});

function configureLoginAuditAfterCommitConnection(string $connectionName): void
{
    config()->set("database.connections.{$connectionName}", [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);
    config()->set('authentication-log.db_connection', $connectionName);
    config()->set('authentication-log.table_name', 'login_audit_after_commit');

    DB::purge($connectionName);

    Schema::connection($connectionName)->create('login_audit_after_commit', function (Blueprint $table): void {
        $table->id();
        $table->string('authenticatable_type');
        $table->unsignedBigInteger('authenticatable_id');
        $table->timestamp('login_at')->nullable();
        $table->boolean('login_successful')->default(false);
        $table->text('user_agent')->nullable();
        $table->char('user_agent_hash', 64)->nullable();
        $table->char('ip_address_hash', 64)->nullable();
        $table->string('device_id')->nullable();
        $table->string('device_name')->nullable();
        $table->boolean('is_trusted')->default(false);
        $table->timestamp('logout_at')->nullable();
        $table->timestamp('last_activity_at')->nullable();
        $table->timestamp('last_seen_at')->nullable();
        $table->boolean('cleared_by_user')->default(false);
        $table->json('location')->nullable();
        $table->boolean('is_suspicious')->default(false);
        $table->text('suspicious_reason')->nullable();
    });
}

function createAfterCommitAuthenticationLog(string $connectionName, int $authenticatableId): AfterCommitAuthenticationLog
{
    $authenticationLog = new AfterCommitAuthenticationLog;
    $authenticationLog->setConnection($connectionName);
    $authenticationLog->forceFill([
        'authenticatable_type' => User::class,
        'authenticatable_id' => $authenticatableId,
        'login_at' => CarbonImmutable::parse('2026-07-30 10:00:00', 'UTC'),
        'login_successful' => false,
    ]);
    $authenticationLog->save();

    return $authenticationLog;
}

function createActualLoginAudit(string $connectionName, int $authenticatableId): LoginAudit
{
    $loginAudit = new LoginAudit;
    $loginAudit->setConnection($connectionName);
    $loginAudit->forceFill([
        'authenticatable_type' => User::class,
        'authenticatable_id' => $authenticatableId,
        'login_at' => CarbonImmutable::parse('2026-07-30 10:00:00', 'UTC'),
        'login_successful' => false,
    ]);
    $loginAudit->save();

    return $loginAudit;
}

function readAfterCommitAuthenticationLog(
    string $connectionName,
    AfterCommitAuthenticationLog $authenticationLog,
): LoginAudit {
    $loginAudit = new LoginAudit;
    $loginAudit->setConnection($connectionName);
    $loginAudit->setTable('login_audit_after_commit');

    return $loginAudit->newQuery()
        ->whereKey($authenticationLog->getKey())
        ->firstOrFail();
}

function createLoginAuditWithoutEvents(
    string $authenticatableType,
    int $authenticatableId,
    CarbonImmutable $loginAt,
): LoginAudit {
    return LoginAudit::withoutEvents(function () use ($authenticatableType, $authenticatableId, $loginAt): LoginAudit {
        $loginAudit = new LoginAudit;
        $loginAudit->forceFill([
            'authenticatable_type' => $authenticatableType,
            'authenticatable_id' => $authenticatableId,
            'device_id' => 'shared-device',
            'login_at' => $loginAt,
            'login_successful' => false,
            'is_suspicious' => false,
        ]);
        $loginAudit->save();

        return $loginAudit;
    });
}
