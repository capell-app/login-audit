<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Health;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\Core\Enums\Diagnostics\DoctorCheckSeverity;
use Capell\Core\Support\TableName;
use Capell\LoginAudit\Actions\InspectLoginAuditHashSecretsAction;
use Capell\LoginAudit\Http\Middleware\UserActivityMiddleware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Override;
use UnexpectedValueException;

final class LoginAuditHealthCheck implements ChecksExtensionHealth
{
    /**
     * The configured authentication-log listener keys that must be wired for
     * the package to capture login, failed-login, and logout events.
     *
     * @var list<string>
     */
    private const array REQUIRED_LISTENER_KEYS = [
        'login',
        'failed',
        'logout',
        'other-device-logout',
    ];

    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }

    /**
     * @return Collection<int, DoctorCheckResultData>
     */
    public static function runDiagnostics(): Collection
    {
        $check = new self;

        return collect([
            $check->storageTableCheck(),
            $check->eventListenersCheck(),
            $check->captureConfigurationCheck(),
            $check->userModelCaptureCheck(),
            $check->activityMiddlewareAliasCheck(),
            $check->hashSecretRotationCheck(),
        ]);
    }

    public static function passed(): bool
    {
        return self::runDiagnostics()
            ->every(static fn (DoctorCheckResultData $result): bool => ! $result->isCriticalFailure());
    }

    /**
     * Asserts the login audit storage table exists so events can be persisted.
     */
    public function storageTableCheck(): DoctorCheckResultData
    {
        $tableName = $this->tableName();
        $tableExists = $this->hasStorageTable();

        return new DoctorCheckResultData(
            label: 'Login Audit: database table present',
            passed: $tableExists,
            message: $tableExists
                ? sprintf('The %s table is present and ready to record authentication events.', $tableName)
                : sprintf('The %s table is missing, so authentication events cannot be recorded.', $tableName),
            remediation: $tableExists
                ? null
                : 'Run the Capell migrations to create the login audit storage table.',
            id: 'legacy.login.audit.storage.table',
        );
    }

    /**
     * Asserts the vendor authentication-log listeners are configured so login,
     * failed-login, and logout events are captured.
     */
    public function eventListenersCheck(): DoctorCheckResultData
    {
        $missingListenerKeys = $this->missingListenerKeys();

        return new DoctorCheckResultData(
            label: 'Login Audit: event listeners registered',
            passed: $missingListenerKeys === [],
            message: $missingListenerKeys === []
                ? 'All authentication event listeners are configured for capture.'
                : 'Missing authentication event listeners: ' . implode(', ', $missingListenerKeys) . '.',
            remediation: $missingListenerKeys === []
                ? null
                : 'Restore the listeners map in config/login-audit.php so login events are recorded.',
            id: 'legacy.login.audit.event.listeners',
        );
    }

    /**
     * Reports previous hash secrets: still needed while retained rows depend on them,
     * and a warning to remove them once none does. Never fails the install.
     */
    public function hashSecretRotationCheck(): DoctorCheckResultData
    {
        try {
            $status = InspectLoginAuditHashSecretsAction::run();
        } catch (UnexpectedValueException) {
            return new DoctorCheckResultData(
                label: (string) __('capell-login-audit::package.health.hash_secret_rotation.label'),
                passed: false,
                message: (string) __('capell-login-audit::package.health.hash_secret_rotation.missing_secret'),
                remediation: (string) __('capell-login-audit::package.health.hash_secret_rotation.missing_secret_remediation'),
                id: 'login.audit.hash.secret.rotation',
            );
        }

        $key = match (true) {
            ! $status->hasPreviousSecrets() => 'none',
            $status->previousSecretsCanBeRemoved() => 'removable',
            default => 'in_use',
        };

        return new DoctorCheckResultData(
            label: (string) __('capell-login-audit::package.health.hash_secret_rotation.label'),
            passed: $key !== 'removable',
            message: (string) __('capell-login-audit::package.health.hash_secret_rotation.' . $key, [
                'count' => $status->previousSecretCount,
                'rows' => $status->dependentRows(),
                'date' => $status->expectedRemovableAt()?->toDateString() ?? '-',
            ]),
            remediation: $key === 'none' ? null : (string) __('capell-login-audit::package.health.hash_secret_rotation.remediation'),
            id: 'login.audit.hash.secret.rotation',
            severity: DoctorCheckSeverity::Warning,
            evidence: [
                'previous_secret_count' => $status->previousSecretCount,
                'dependent_rows' => $status->dependentRows(),
                'uses_app_key_fallback' => $status->usesAppKeyFallback,
                'warning_count' => $key === 'in_use' ? 1 : 0,
            ],
        );
    }

    /**
     * Asserts the frontend activity middleware alias is registered so logged-in
     * frontend users have their last-seen activity updated.
     */
    public function activityMiddlewareAliasCheck(): DoctorCheckResultData
    {
        $aliasRegistered = $this->hasActivityMiddlewareAlias();

        return new DoctorCheckResultData(
            label: 'Login Audit: visitor activity tracking registered',
            passed: $aliasRegistered,
            message: $aliasRegistered
                ? 'The frontend.activity middleware alias is registered.'
                : 'The frontend.activity middleware alias is not registered.',
            remediation: $aliasRegistered
                ? null
                : 'Ensure LoginAuditServiceProvider registers the frontend.activity middleware alias.',
            id: 'legacy.login.audit.frontend.activity.middleware',
        );
    }

    /**
     * Asserts vendor capture writes to the package table and uses the package
     * listener map at runtime.
     */
    public function captureConfigurationCheck(): DoctorCheckResultData
    {
        $ready = $this->hasCaptureConfiguration();

        return new DoctorCheckResultData(
            label: (string) __('capell-login-audit::package.health.capture_configuration.label'),
            passed: $ready,
            message: $ready
                ? (string) __('capell-login-audit::package.health.capture_configuration.ready')
                : (string) __('capell-login-audit::package.health.capture_configuration.not_ready'),
            remediation: $ready
                ? null
                : (string) __('capell-login-audit::package.health.capture_configuration.remediation'),
            id: 'legacy.login.audit.capture.configuration',
        );
    }

    public function userModelCaptureCheck(): DoctorCheckResultData
    {
        $model = config('auth.providers.users.model');
        // Every Eloquent user that signs in is audited; the upstream trait is
        // no longer needed, so only a non-Eloquent user provider is a gap.
        $ready = is_string($model) && is_a($model, Model::class, true);

        return new DoctorCheckResultData(
            label: (string) __('capell-login-audit::package.health.user_model.label'),
            passed: $ready,
            message: $ready
                ? (string) __('capell-login-audit::package.health.user_model.ready')
                : (string) __('capell-login-audit::package.health.user_model.not_ready'),
            remediation: $ready ? null : (string) __('capell-login-audit::package.health.user_model.remediation'),
            id: 'login.audit.user.model',
            severity: DoctorCheckSeverity::Warning,
        );
    }

    public function hasStorageTable(): bool
    {
        return Schema::hasTable($this->tableName());
    }

    /**
     * @return list<string>
     */
    public function missingListenerKeys(): array
    {
        $listeners = config('login-audit.listeners', []);

        if (! is_array($listeners)) {
            return self::REQUIRED_LISTENER_KEYS;
        }

        return array_values(array_filter(
            self::REQUIRED_LISTENER_KEYS,
            static function (string $listenerKey) use ($listeners): bool {
                $listenerClass = $listeners[$listenerKey] ?? null;

                return ! is_string($listenerClass) || ! class_exists($listenerClass);
            },
        ));
    }

    public function hasActivityMiddlewareAlias(): bool
    {
        $registeredAlias = Route::getMiddleware()['frontend.activity'] ?? null;

        return $registeredAlias === UserActivityMiddleware::class;
    }

    public function hasCaptureConfiguration(): bool
    {
        return config('authentication-log.table_name') === $this->tableName()
            && config('authentication-log.listeners') === config('login-audit.listeners')
            && config('authentication-log.events') === config('login-audit.events');
    }

    private function tableName(): string
    {
        return TableName::resolve(Config::string('login-audit.table_name', 'login_audit'));
    }
}
