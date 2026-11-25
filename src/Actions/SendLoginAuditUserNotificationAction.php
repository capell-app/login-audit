<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Notifications\FailedLoginNotification;
use Capell\LoginAudit\Notifications\NewDeviceNotification;
use Capell\LoginAudit\Notifications\SuspiciousActivityNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Rappasoft\LaravelAuthenticationLog\Helpers\NotificationRateLimiter;
use Rappasoft\LaravelAuthenticationLog\Services\WebhookService;
use ReflectionClass;

/**
 * Tells the account holder about their own sign-in: a new device, a failed
 * attempt or suspicious activity, each behind its own setting and rate limit.
 *
 * @method static list<string> run(LoginAudit $loginAudit, bool $isNewDevice, bool $becameSuspicious)
 */
final class SendLoginAuditUserNotificationAction
{
    use AsFake;
    use AsObject;

    private const string FAILED_DEVICE_FINDING = 'successful_login_after_failed_device_attempt';

    /**
     * @return list<string> the notification keys that were sent
     */
    public function handle(LoginAudit $loginAudit, bool $isNewDevice, bool $becameSuspicious): array
    {
        $user = $this->accountHolder($loginAudit);

        if (! $user instanceof Model) {
            return [];
        }

        $findings = $becameSuspicious ? $this->findings($loginAudit) : [];
        $sent = [];

        if ($loginAudit->login_successful
            && ($isNewDevice || $this->hasFinding($findings, self::FAILED_DEVICE_FINDING))
            && ! $this->isNewAccount($user)
        ) {
            WebhookService::send('new_device', $loginAudit, $user);

            if ($this->notify($user, 'new-device', NewDeviceNotification::class, [$loginAudit], 3)) {
                $sent[] = 'new-device';
            }
        }

        if (! $loginAudit->login_successful
            && $this->notify($user, 'failed-login', FailedLoginNotification::class, [$loginAudit], 5)
        ) {
            $sent[] = 'failed-login';
        }

        if ($becameSuspicious) {
            WebhookService::send('suspicious', $loginAudit, $user);

            if ($this->notify($user, 'suspicious-activity', SuspiciousActivityNotification::class, [$loginAudit, $findings], 3)) {
                $sent[] = 'suspicious-activity';
            }
        }

        return $sent;
    }

    /**
     * Resolved by hand rather than through the morph relation: a row whose
     * type no longer names a loadable model must not stop the audit.
     */
    private function accountHolder(LoginAudit $loginAudit): ?Model
    {
        $type = $loginAudit->authenticatable_type;
        $key = $loginAudit->authenticatable_id;

        if (! is_string($type) || $key === null) {
            return null;
        }

        $class = Relation::getMorphedModel($type) ?? $type;

        if (! class_exists($class) || ! is_a($class, Model::class, true)) {
            return null;
        }

        return $class::query()->find($key);
    }

    /**
     * @param  class-string<Notification>  $defaultTemplate
     * @param  list<mixed>  $arguments
     */
    private function notify(Model $user, string $key, string $defaultTemplate, array $arguments, int $defaultRateLimit): bool
    {
        if (! (bool) Config::get('login-audit.notifications.' . $key . '.enabled', false) || ! method_exists($user, 'notify')) {
            return false;
        }

        $template = Config::get('login-audit.notifications.' . $key . '.template');

        if (! is_string($template) || ! is_a($template, Notification::class, true)) {
            $template = $defaultTemplate;
        }

        $rateLimitKey = str_replace('-', '_', $key) . ':' . $user->getMorphClass() . ':' . $this->keyString($user);

        if (! NotificationRateLimiter::shouldSend(
            $rateLimitKey,
            max(1, Config::integer('login-audit.notifications.' . $key . '.rate_limit', $defaultRateLimit)),
            max(1, Config::integer('login-audit.notifications.' . $key . '.rate_limit_decay', 60)),
        )) {
            return false;
        }

        $user->notify(new ReflectionClass($template)->newInstanceArgs($arguments));

        return true;
    }

    /**
     * An account created moments ago signs in from its first device by
     * definition; telling its owner about a "new device" is noise.
     */
    private function isNewAccount(Model $user): bool
    {
        $column = $user->getCreatedAtColumn();
        $createdAt = $column === null ? null : $user->getAttribute($column);

        if (! $createdAt instanceof CarbonInterface) {
            return false;
        }

        $thresholdMinutes = Config::integer('login-audit.notifications.new-device.new_user_threshold_minutes', 1);

        return $createdAt->diffInMinutes(CarbonImmutable::now(), true) < $thresholdMinutes;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function findings(LoginAudit $loginAudit): array
    {
        $decoded = is_string($loginAudit->suspicious_reason)
            ? json_decode($loginAudit->suspicious_reason, true)
            : null;

        return is_array($decoded) ? array_values(array_filter($decoded, is_array(...))) : [];
    }

    /**
     * @param  list<array<array-key, mixed>>  $findings
     */
    private function hasFinding(array $findings, string $type): bool
    {
        return array_any($findings, static fn (array $finding): bool => ($finding['type'] ?? null) === $type);
    }

    private function keyString(Model $user): string
    {
        $key = $user->getKey();

        return is_int($key) || is_string($key) ? (string) $key : '';
    }
}
