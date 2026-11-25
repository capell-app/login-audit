<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Data\LoginDeviceData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cookie;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Rappasoft\LaravelAuthenticationLog\Helpers\DeviceFingerprint;

/**
 * Identifies the browser a sign-in came from.
 *
 * The upstream fingerprint hashes the version-stripped user agent, the client
 * address and two Accept headers. Browsers now send a frozen user agent, so
 * two different computers running the same browser on one network produce the
 * same fingerprint and the second one is never reported as a new device.
 *
 * A browser that keeps a session is therefore recognised by a random token in
 * its own long-lived cookie: a browser without the cookie is a new device,
 * whatever network it is on. Only a hash of the token is stored, so the audit
 * table cannot be used to forge the cookie. Clients without a session (which
 * cannot be relied on to return a cookie) keep the upstream fingerprint.
 *
 * @method static LoginDeviceData run(Request $request)
 */
final class ResolveLoginDeviceAction
{
    use AsFake;
    use AsObject;

    public const string DEFAULT_COOKIE_NAME = 'capell_login_device';

    private const string REQUEST_ATTRIBUTE = 'capell.login-audit.device-token';

    private const int DEFAULT_LIFETIME_DAYS = 400;

    public static function cookieName(): string
    {
        $name = config('login-audit.device_cookie.name');

        return is_string($name) && trim($name) !== '' ? trim($name) : self::DEFAULT_COOKIE_NAME;
    }

    public function handle(Request $request): LoginDeviceData
    {
        $name = DeviceFingerprint::generateDeviceName($request);

        if (! $request->hasSession()) {
            return new LoginDeviceData(DeviceFingerprint::generate($request), $name);
        }

        return new LoginDeviceData(
            hash('sha256', 'capell-login-device:' . $this->token($request)),
            $name,
        );
    }

    private function token(Request $request): string
    {
        // A failed attempt and the sign-in that follows can share one request;
        // both must see the token issued by the first of them.
        $issued = $request->attributes->get(self::REQUEST_ATTRIBUTE);

        if ($this->isToken($issued)) {
            return $issued;
        }

        $token = $request->cookie(self::cookieName());

        if (! $this->isToken($token)) {
            $token = bin2hex(random_bytes(32));
        }

        $request->attributes->set(self::REQUEST_ATTRIBUTE, $token);

        // Queued on every sign-in event so an existing cookie's lifetime is
        // renewed while the browser stays in use.
        $domain = Config::get('session.domain');

        Cookie::queue(Cookie::make(
            name: self::cookieName(),
            value: $token,
            minutes: max(1, Config::integer('login-audit.device_cookie.lifetime_days', self::DEFAULT_LIFETIME_DAYS)) * 1440,
            path: '/',
            domain: is_string($domain) && $domain !== '' ? $domain : null,
            secure: $request->isSecure() || (bool) Config::get('session.secure'),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        ));

        return $token;
    }

    /**
     * @phpstan-assert-if-true string $value
     */
    private function isToken(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value) === 1;
    }
}
