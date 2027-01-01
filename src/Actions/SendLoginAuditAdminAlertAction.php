<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\Admin\Actions\Notifications\ResolveAdminNotificationRecipientsAction;
use Capell\Admin\Support\Users\AccountEmail;
use Capell\LoginAudit\Data\LoginAuditEventData;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Models\LoginAudit;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * @method static void run(LoginAudit $loginAudit, string $alertType)
 */
final class SendLoginAuditAdminAlertAction
{
    use AsFake;
    use AsObject;
    use Localizable;

    public const string NOTIFICATION_GROUP = 'login_audit_security_alerts';

    public function handle(LoginAudit $loginAudit, string $alertType): void
    {
        $recipients = ResolveAdminNotificationRecipientsAction::run(self::NOTIFICATION_GROUP);

        foreach ($recipients as $recipient) {
            if (! $recipient instanceof Authenticatable) {
                continue;
            }

            // Each administrator reads it in their own language, not in that of the person who signed in.
            $this->withLocale(
                AccountEmail::locale($recipient),
                fn () => $this->sendFilamentNotification($loginAudit, $alertType, $recipient),
            );
        }
    }

    private function sendFilamentNotification(LoginAudit $loginAudit, string $alertType, Authenticatable&Model $recipient): void
    {
        $notification = Notification::make('login-audit-' . $alertType . '-' . $this->stringValue($loginAudit->getKey()))
            ->title($this->title($alertType))
            ->body($this->body($loginAudit))
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->danger()
            ->persistent()
            ->actions([
                Action::make('viewLoginAudit')
                    ->label(__('capell-login-audit::settings.view_login_audit'))
                    ->icon(Heroicon::OutlinedArrowRight)
                    ->link()
                    ->close()
                    ->url(LoginAuditResource::getUrl()),
            ]);

        try {
            // Kept first: a live update that cannot be delivered must not lose the alert itself.
            if (Schema::hasTable('notifications')) {
                $notification->sendToDatabase($recipient);
            }

            $notification->broadcast($recipient);
        } catch (Throwable $throwable) {
            report($throwable);
        }
    }

    private function title(string $alertType): string
    {
        return match ($alertType) {
            'new_device' => $this->translation('capell-login-audit::settings.alert_new_device_title'),
            'failed_login' => $this->translation('capell-login-audit::settings.alert_failed_login_title'),
            'suspicious_login' => $this->translation('capell-login-audit::settings.alert_suspicious_login_title'),
            default => $this->translation('capell-login-audit::settings.alert_login_audit_title'),
        };
    }

    private function body(LoginAudit $loginAudit): string
    {
        $event = LoginAuditEventData::fromRecord($loginAudit);
        // Filament prints this as HTML, and people choose their own name.
        $value = __('capell-login-audit::settings.alert_body', [
            'person' => e($event->userLabel()),
            'device' => e($event->deviceLabelOrMissing()),
            'time' => $event->occurredAt?->isoFormat('LLL') ?? $this->translation('capell-admin::generic.missing'),
        ]);

        return is_string($value) ? $value : '';
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value)
            ? (string) $value
            : '';
    }

    private function translation(string $key): string
    {
        $value = __($key);

        return is_string($value) ? $value : $key;
    }
}
