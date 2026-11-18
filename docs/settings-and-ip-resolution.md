# Settings And IP Resolution

Login Audit wraps `rappasoft/laravel-authentication-log`, stores Capell-owned audit rows, adds settings, and registers a frontend activity middleware alias.

## Runtime Surface

| Surface              | Code                                                        |
| -------------------- | ----------------------------------------------------------- |
| Model                | `Capell\LoginAudit\Models\LoginAudit`                       |
| Observer             | `LoginAuditObserver` on the vendor authentication log model |
| Middleware alias     | `frontend.activity`                                         |
| Settings group       | `login_audit`                                               |
| Protected table      | `login-audit.table_name`, default `login_audit`             |
| Admin bridge         | `LoginAuditAdminBridge`                                     |
| User schema extender | `LoginAuditUserSchemaExtender`                              |

## Config Keys

| Key                                              | Use                                                                                              |
| ------------------------------------------------ | ------------------------------------------------------------------------------------------------ |
| `login-audit.table_name`                         | Audit table name.                                                                                |
| `login-audit.db_connection`                      | Optional database connection for audit rows.                                                     |
| `login-audit.events`                             | Auth events the package listens to.                                                              |
| `login-audit.listeners`                          | Listener classes for those events.                                                               |
| `login-audit.notifications.new-device.enabled`   | Sends new-device notifications.                                                                  |
| `login-audit.notifications.failed-login.enabled` | Sends failed-login notifications.                                                                |
| `login-audit.admin_alerts.new_devices`           | Sends Capell admin alerts for first-seen devices.                                                |
| `login-audit.admin_alerts.failed_logins`         | Sends Capell admin alerts for failed logins when enabled.                                        |
| `login-audit.admin_alerts.suspicious_logins`     | Sends Capell admin alerts for suspicious login rows.                                             |
| `login-audit.purge`                              | Retention window used by cleanup.                                                                |
| `login-audit.behind_cdn`                         | CDN IP header config, or `false`.                                                                |
| `login-audit.unknown_account_rate_limit`         | Unknown-account rows written per client address: `max_attempts` per `decay_seconds` (30 per 60). |

## CDN IP Resolution

`ResolveLoginAuditIpAddressAction` returns null when IP tracking is disabled by settings. When `login-audit.behind_cdn` is configured, it reads the configured server header instead of `Request::ip()`.

```php
// config/login-audit.php
'behind_cdn' => [
    'http_header_field' => 'HTTP_CF_CONNECTING_IP',
],
```

Only set this when the application is actually behind a trusted CDN or proxy. A spoofable header is worse than no IP logging.

## User Agent Retention

New audit rows store a coarse summary such as `Chrome 131; Windows; desktop`: browser family and major version, platform family, and device class. Unknown clients use fixed unknown labels. Minor versions, operating-system versions, device models and arbitrary client tokens are discarded. A keyed hash of the original request user agent remains available for session matching; activity and logout updates preserve that hash.

Existing raw user-agent values are left unchanged. No migration rewrites historical evidence. The existing daily `authentication-log:purge` retention path removes those rows when they expire (90 days by default, or the configured `login_audit.retention_days`). Keep Laravel's scheduler running; shortening retention deletes complete audit rows and cannot be undone.

## Optional Location Lookup

Location lookup is off by default. Enabling `login_audit.enable_geo_location` alone does not enable a lookup: the application must also explicitly set `geoip.service` to a named entry in `geoip.services`, with an available provider class. Configure that provider's credentials or local database in the host application before enabling the setting. Login Audit ships no provider credentials or location database. With no configured provider, both successful and failed events keep location lookup disabled.

Location-change detection needs stored locations from a working provider. The package does not infer a location from an IP hash. Provider availability checks do not prove credentials, connectivity or the database are valid.

## Detection Windows And Host Integrations

The settings screen controls the repeated-failure threshold and minute window. Developers configure `login-audit.suspicious.failed_device_window_hours` (24), `location_window_minutes` (60), `usual_hours` (09:00–17:59 inclusive) and `timezone` (application timezone when null) in application configuration. The unusual-hours check must also be enabled in settings.

Failed attempts are recorded for existing users whose model uses the authentication logging trait. Unknown-account attempts are recorded as actorless rows. The submitted identifier is lower-cased, trimmed and stored only as a keyed hash (`identifier_hash`); the raw address and the password are never retained. These rows follow the same retention as other rows, and a data subject's export and erasure include rows whose hash matches the subject's email.

The `Approve:TwoFactorReset` permission and `allow_staff_approved_two_factor_resets` setting are host integration points. The host application must implement verification, approval, notifications and auditing; the Capell App consumes both through its two-factor reset policy. Access Gate has no direct bridge in this package; authentication events remain the integration boundary.
