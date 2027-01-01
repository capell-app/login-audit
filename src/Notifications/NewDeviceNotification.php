<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Notifications;

use Capell\Admin\Notifications\Concerns\NamesTheSite;
use Capell\Admin\Support\Users\AccountEmail;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\LoginAudit\Notifications\Concerns\ResolvesLoginAuditChannels;
use Illuminate\Foundation\Auth\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\HtmlString;
use Override;
use Rappasoft\LaravelAuthenticationLog\Notifications\NewDevice;

/**
 * The upstream notification, deliverable to a user model that does not carry
 * the upstream trait. It is signed by the sites the person works on; someone
 * who works on none gets the upstream email, which names the application.
 */
class NewDeviceNotification extends NewDevice
{
    use NamesTheSite;
    use ResolvesLoginAuditChannels;

    /**
     * @return array<int, string>
     */
    #[Override]
    public function via(mixed $notifiable): array
    {
        return $this->loginAuditChannels($notifiable);
    }

    #[Override]
    public function toMail(mixed $notifiable): MailMessage
    {
        $sites = $notifiable instanceof User
            ? SiteAccess::forActor($notifiable, acrossAssignedSites: true)->query(Site::class)->with('defaultDomain')->orderBy('name')->get()
            : collect();

        if (! $notifiable instanceof User || $sites->isEmpty()) {
            $mail = parent::toMail($notifiable);

            if ($mail instanceof MailMessage) {
                $mail->viewData['browser'] = $this->asWritten($this->authenticationLog->getAttribute('user_agent'));
            }

            return $mail;
        }

        $domain = $sites->map(static fn (Site $site): ?SiteDomain => $site->defaultDomain)->first(static fn (?SiteDomain $domain): bool => $domain instanceof SiteDomain);
        $siteUrl = $domain instanceof SiteDomain ? $domain->full_url : Config::string('app.url');
        $siteName = AccountEmail::siteName($notifiable, $siteUrl);

        return (new MailMessage)
            ->subject((string) __('Your :app account logged in from a new device.', ['app' => $siteName]))
            ->markdown('capell-login-audit::mail.new-device', [
                'siteName' => $siteName,
                'siteUrl' => $siteUrl,
                'signOff' => $this->asWritten($siteName),
                'intro' => $this->lineNaming('Your :app account logged in from a new device.', ['app' => $siteName]),
                'account' => $this->asWritten($notifiable->getAttribute('email')),
                'time' => $this->authenticationLog->login_at?->toDateTimeString(),
                'browser' => $this->asWritten($this->authenticationLog->getAttribute('user_agent')),
                'location' => $this->location(),
            ]);
    }

    private function location(): ?HtmlString
    {
        $location = $this->authenticationLog->getAttribute('location');

        if (! is_array($location) || ($location['default'] ?? null) !== false) {
            return null;
        }

        $city = $location['city'] ?? null;
        $state = $location['state'] ?? null;

        return $this->asWritten((is_string($city) ? $city : __('Unknown City')) . ', ' . (is_string($state) ? $state : __('Unknown State')));
    }

    private function asWritten(mixed $words): HtmlString
    {
        return new HtmlString($this->plainText(is_string($words) ? $words : ''));
    }
}
