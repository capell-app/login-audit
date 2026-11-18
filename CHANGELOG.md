# Changelog

All notable changes to `capell-app/login-audit` will be documented in this file.

## Unreleased

- Recorded failed attempts on unknown accounts as actorless rows holding a keyed hash of the identifier, with retention, privacy export and erasure covered.
- Added a security weakness check with package-owned posture evidence.

- Rebuilt the access log index around investigation: a labelled Successful/Failed outcome, an Active/Ended session state, decoded suspicious findings, and device or browser context now read directly from a typed event projection, with the IP fingerprint abbreviated until an Inspect action reveals and copies the full pseudonymous value.
- Added Access status, Suspicious, and Session filters to the access log resource and the user access history relation manager, keeping CSV export secondary and behaviourally unchanged.
- Added a geo-location setting that syncs vendor location lookup for new-device and failed-login events.
- Documented the host session-store boundary for destructive logout controls and reconciled the completed improvement plan.
- Added Capell admin alerts for new-device, failed-login, and suspicious-login audit events with settings-backed toggles.
- Added suspicious-login detection for repeated failures, failed-device success, rapid country changes, and optional unusual login hours.
- Added CSV export actions to the Login Audit resource and user authentication history relation manager.
- Added route-backed Capell runner captures for the user edit access summary and user authentication history relation manager.
- Added trusted-device, device-name, and last-activity surfaces to Login Audit resource tables and user relation manager history.
- Added daily authentication-log purging with retention synced into the vendor purge command and a last-purged settings timestamp recorded after successful scheduled runs.
- Added admin activity tracking controls and a last-seen write throttle to reduce per-request write volume.
- Added a Login Audit capture configuration health check that verifies vendor authentication-log capture targets the package table and listener map.
- Added real Laravel auth event coverage for successful and failed authentication logs.

- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.

### Upgrade existing User models

Add `Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable` to the User model configured in `auth.providers.users.model`. Existing applications need this change even after upgrading the package. Diagnostics reports a warning until the trait is present.

```php
use Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable;

class User extends Authenticatable
{
    use AuthenticationLoggable;
}
```

Verify a successful sign-in and an incorrect password for an existing account in Access Logs. Attempts for unknown identifiers are stored without a user and with only a keyed hash of the identifier, never the address that was typed. They follow the same retention and are included in a data subject's export and erasure when the subject's email matches. The default retention is 90 days in both configuration and settings; existing saved settings keep their configured retention.

## 2026-06-03

- Replaced the stubbed `LoginAuditHealthCheck` with a real Diagnostics probe that verifies the `login_audit` storage table exists, the vendor authentication-log listeners are wired, and the `frontend.activity` middleware alias is registered.
- Fixed `UserActivityMiddleware` so it stamps `last_seen_at` on the most recent matching session instead of an arbitrary historical row, aligning its ordering with `AdminActivityMiddleware`.
- Clarified the defensive `filament-authentication-log` resource alias that shims the upstream `AutenticationLogResource` config typo.
- Translated the Login Audit dashboard settings contributor label and group strings.
- Rewrote the marketplace summary, package description, and composer description, and promoted the committed admin screenshots into the marketplace manifest.
