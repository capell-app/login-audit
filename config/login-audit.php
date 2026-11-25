<?php

declare(strict_types=1);

use Capell\LoginAudit\Listeners\FailedLoginListener;
use Capell\LoginAudit\Listeners\LoginListener;
use Capell\LoginAudit\Listeners\LogoutListener;
use Capell\LoginAudit\Listeners\OtherDeviceLogoutListener;
use Capell\LoginAudit\Notifications\FailedLoginNotification;
use Capell\LoginAudit\Notifications\NewDeviceNotification;
use Capell\LoginAudit\Notifications\SuspiciousActivityNotification;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;

return [
    // The database table name
    // You can change this if the database keys get too long for your driver
    'table_name' => 'login_audit',

    // The database connection where the login_audit table resides. Leave empty to use the default
    'db_connection' => null,

    // Keyed hashing prevents retained IP fingerprints from being reversed with a small lookup table.
    'hash_secret' => env('CAPELL_LOGIN_AUDIT_HASH_SECRET', env('APP_KEY')),

    // Secrets the hash secret has been rotated away from, comma-separated. New rows always use
    // hash_secret; lookups, privacy export and erasure also match rows written under these.
    // Remove a value once `php artisan login-audit:hash-secrets` reports no row still depends on it.
    // While hash_secret falls back to APP_KEY, Laravel's APP_PREVIOUS_KEYS are accepted as well.
    'previous_hash_secrets' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS', '')),
    ))),

    // The events the package listens for to log
    'events' => [
        'login' => Login::class,
        'failed' => Failed::class,
        'logout' => Logout::class,
        'other-device-logout' => OtherDeviceLogout::class,
    ],

    'listeners' => [
        'login' => LoginListener::class,
        'failed' => FailedLoginListener::class,
        'logout' => LogoutListener::class,
        'other-device-logout' => OtherDeviceLogoutListener::class,
    ],

    'notifications' => [
        'new-device' => [
            // Send the NewDevice notification
            'enabled' => true,

            // Use torann/geoip to attempt to get a location
            'location' => false,

            // The Notification class to send. A replacement should extend this
            // class, so it still reaches a user model without the upstream trait.
            'template' => NewDeviceNotification::class,

            // At most this many per account in each decay window (minutes)
            'rate_limit' => 3,
            'rate_limit_decay' => 60,

            // An account younger than this many minutes is signing in from its first device
            'new_user_threshold_minutes' => 1,
        ],
        'failed-login' => [
            // Send the FailedLogin notification
            'enabled' => false,

            // Use torann/geoip to attempt to get a location
            'location' => false,

            // The Notification class to send
            'template' => FailedLoginNotification::class,

            'rate_limit' => 5,
            'rate_limit_decay' => 60,
        ],
        'suspicious-activity' => [
            // Send the SuspiciousActivity notification
            'enabled' => false,

            // The Notification class to send
            'template' => SuspiciousActivityNotification::class,

            'rate_limit' => 3,
            'rate_limit_decay' => 60,
        ],
    ],

    // A browser that keeps a session is recognised by a random token in this
    // cookie, so a second computer on the same network is still a new device.
    // Only a hash of the token is stored. The cookie is strictly necessary for
    // account security and holds nothing else.
    'device_cookie' => [
        'name' => 'capell_login_device',
        'lifetime_days' => 400,
    ],

    'admin_alerts' => [
        'new_devices' => true,
        'failed_logins' => false,
        'suspicious_logins' => true,
    ],

    'suspicious' => [
        'enabled' => true,
        'failed_login_threshold' => 5,
        'failed_login_window_minutes' => 60,
        'failed_device_window_hours' => 24,
        'location_window_minutes' => 60,
        'check_unusual_times' => false,
        // Null preserves the application timezone used by existing installations.
        'timezone' => null,
        'usual_hours' => [9, 10, 11, 12, 13, 14, 15, 16, 17],
    ],

    // When the clean-up command is run, delete old logs greater than `purge` days
    // Don't schedule the clean-up command if you want to keep logs forever.
    'purge' => 90,

    // Failed attempts on unknown accounts are written as actorless rows. Writes are limited per client
    // address (max_attempts per decay_seconds) so repeated guesses cannot flood the table.
    'unknown_account_rate_limit' => [
        'max_attempts' => 30,
        'decay_seconds' => 60,
    ],

    // If you are behind a CDN proxy, set 'behind_cdn.http_header_field' to the corresponding http header field of your CDN
    // For Cloudflare: https://developers.cloudflare.com/fundamentals/get-started/reference/http-request-headers/
    //    'behind_cdn' => [
    //        'http_header_field' => 'HTTP_CF_CONNECTING_IP' // used by Cloudflare
    //    ],

    // If you are not a CDN user, use false
    'behind_cdn' => false,
];
