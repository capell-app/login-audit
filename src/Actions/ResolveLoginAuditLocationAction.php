<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Illuminate\Support\Facades\Config;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Looks an address up through torann/geoip when the host installed it and the
 * location setting for this kind of sign-in is on.
 *
 * @method static array<array-key, mixed>|null run(?string $ipAddress, string $notification)
 */
final class ResolveLoginAuditLocationAction
{
    use AsFake;
    use AsObject;

    /**
     * @return array<array-key, mixed>|null
     */
    public function handle(?string $ipAddress, string $notification): ?array
    {
        if ($ipAddress === null
            || ! (bool) Config::get('login-audit.notifications.' . $notification . '.location', false)
            || ! function_exists('geoip')
        ) {
            return null;
        }

        try {
            $geoip = geoip();
            $location = is_object($geoip) && method_exists($geoip, 'getLocation') ? $geoip->getLocation($ipAddress) : null;
        } catch (Throwable $throwable) {
            // A lookup failure must not stop the sign-in being recorded.
            report($throwable);

            return null;
        }

        return is_object($location) && method_exists($location, 'toArray') ? (array) $location->toArray() : null;
    }
}
