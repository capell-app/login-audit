# Changelog

All notable changes to `capell-app/login-audit` will be documented in this file.

## Unreleased

- An alert to administrators shows the name of the person exactly as it was typed.
- The reasons beside a suspicious sign-in, and the alert to an administrator, are in the language of whoever reads them.
- An alert reads the accounts that hold a role, not every account of the site.
- The access log history of a user opens from **Security & Access** on their page. It is no longer a tab.
- Every mail about a sign-in shows the browser's name as it was sent.
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
- The email about a sign-in from a new device names the site the person works on and links to its address, instead of the application's name and address. Someone who works on no site still gets the application's name. This needs Core and Admin 1.0.100.
- Access logs and the dashboard panel open when a sign-in belongs to an account without a screen in the admin, such as a customer. One such sign-in used to end the whole list in a server error.
- Access logs can be sorted by the person's name. Sorting by that column used to end in a server error.
- The "Show Access Logs on Users" switch and the unused "Show Access Logs" setting are removed. User records now always show the "Security & access" summary (recent logins, failed attempts, devices and active sessions) to users who may view login audits, the same permission the login history tab on the user needs; other users see neither. A site that had switched the panel off will see it after upgrading; settings migrations delete the stored values. The rarely changed retention and failed-login settings now sit in a collapsed Advanced section.
- Fixed new-device emails never being sent for a second computer on the same network. A browser that keeps a session is now recognised by a random token in its own `capell_login_device` cookie (HttpOnly, SameSite=Lax, Secure on HTTPS, 400 days; only a hash of the token is stored), instead of a fingerprint of the user agent, address and Accept headers that every identical browser on one network shares. Requests without a session keep the fingerprint. Existing rows stay valid; each browser is reported as a new device once, the first time it signs in after upgrading.
- Login Audit now records every Eloquent user that signs in. The host User model no longer needs `Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable` or a direct requirement on `rappasoft/laravel-authentication-log`; the `authentications` relation is supplied to the configured user model when it does not declare one.
- Fixed sign-in failing with a missing audit table when the package was present but not installed: the upstream listeners are replaced by the package's own wherever they were registered, and those do nothing until the package is installed.
- An alert to the administrators reads only the administrators' accounts. It read every account and asked about the rights of each, so on a site with many accounts a sign-in from a new device could take very long.
- New-device, failed-login and suspicious-activity emails are now decided in one place, after the audit row is committed, and read `login-audit.notifications.*` (including `rate_limit`, `rate_limit_decay` and `new_user_threshold_minutes`). The default templates are the package's own notification classes; a replacement template should extend them.
- Added a supported hash secret rotation: `CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS` keeps rows written under a rotated secret matching for logout, last-seen activity, privacy export and erasure, while new rows always use the current secret. While the secret falls back to `APP_KEY`, Laravel's `APP_PREVIOUS_KEYS` are accepted too. New rows record a non-reversible `hash_key_id`, and `php artisan login-audit:hash-secrets` and a Diagnostics check report when a previous secret can be removed.
- Recorded failed attempts on unknown accounts as actorless rows holding a keyed hash of the identifier, with retention, privacy export and erasure covered.
- A sign-in, failed attempt or sign-out no longer ends in an error page when its record cannot be written or its email cannot be sent. The failure is reported to the error log instead.
- Added a security weakness check with package-owned posture evidence.

- Rebuilt the access log index around investigation: a labelled Successful/Failed outcome, an Active/Ended session state, decoded suspicious findings, and device or browser context now read directly from a typed event projection, with the IP fingerprint abbreviated until an Inspect action reveals and copies the full pseudonymous value.
- Added Access status, Suspicious, and Session filters to the access log resource and the user access history relation manager, keeping CSV export secondary and behaviourally unchanged.
- Security alerts in the admin name the account, the device and the time, instead of a record number and a long code. An alert is kept even when the live update of the screen fails.
- Added a geo-location setting that syncs vendor location lookup for new-device and failed-login events.
- Documented the host session-store boundary for destructive logout controls and reconciled the completed improvement plan.
- Added Capell admin alerts for new-device, failed-login, and suspicious-login audit events with settings-backed toggles.
- Added suspicious-login detection for repeated failures, failed-device success, rapid country changes, and optional unusual login hours.
- The emails about a new device, a failed sign-in and suspicious activity are written in German for people who use German. The email about a new device no longer has an empty line for the address.
- Added CSV export actions to the Login Audit resource and user authentication history relation manager.
- Added route-backed Capell runner captures for the user edit access summary and user authentication history relation manager.
- Added trusted-device, device-name, and last-activity surfaces to Login Audit resource tables and user relation manager history.
- Added daily authentication-log purging with retention synced into the vendor purge command and a last-purged settings timestamp recorded after successful scheduled runs.
- Added admin activity tracking controls and a last-seen write throttle to reduce per-request write volume.
- Added a Login Audit capture configuration health check that verifies vendor authentication-log capture targets the package table and listener map.
- Added real Laravel auth event coverage for successful and failed authentication logs.

- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.

### Upgrade: the User model needs no Login Audit code

Login Audit records every Eloquent user that signs in. Remove `Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable` from the User model and any direct `rappasoft/laravel-authentication-log` requirement from the application if they were added only for Login Audit; keeping them is harmless. A custom notification template should extend the package's `NewDeviceNotification`, `FailedLoginNotification` or `SuspiciousActivityNotification`.

Browsers are recognised by the `capell_login_device` cookie, so each browser is reported as a new device once after this upgrade. Add the cookie to the site's cookie notice as strictly necessary for account security.

Verify a successful sign-in and an incorrect password for an existing account in Access Logs. Attempts for unknown identifiers are stored without a user and with only a keyed hash of the identifier, never the address that was typed. They follow the same retention and are included in a data subject's export and erasure when the subject's email matches. The default retention is 90 days in both configuration and settings; existing saved settings keep their configured retention.

## 2026-06-03

- Replaced the stubbed `LoginAuditHealthCheck` with a real Diagnostics probe that verifies the `login_audit` storage table exists, the vendor authentication-log listeners are wired, and the `frontend.activity` middleware alias is registered.
- Fixed `UserActivityMiddleware` so it stamps `last_seen_at` on the most recent matching session instead of an arbitrary historical row, aligning its ordering with `AdminActivityMiddleware`.
- Clarified the defensive `filament-authentication-log` resource alias that shims the upstream `AutenticationLogResource` config typo.
- Translated the Login Audit dashboard settings contributor label and group strings.
- Rewrote the marketplace summary, package description, and composer description, and promoted the committed admin screenshots into the marketplace manifest.
