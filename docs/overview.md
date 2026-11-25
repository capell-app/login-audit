# Login Audit

<!-- prettier-ignore-start -->

Administrators get a list of sign-ins to the admin area and failed attempts on both existing and unknown accounts. Each line shows who signed in, on which device and whether it worked, and you can filter the list. A developer switches recording on once, and Diagnostics warns when that step is missing.

Capell marks an attempt as suspicious after repeated failures, or when a device that failed in the last 24 hours then gets in. A new device signing in raises a notification too. Administrators see these in the admin with a link to the list, and the number of failures and their time window are set on the settings screen.

Only global administrators with the right permission can open the list, which is read-only. By default, the address a sign-in came from is not stored. A code made from it is kept, so two sign-ins from the same address still match.

Records are kept for 90 days by default, and a daily clean-up removes older ones. That clean-up needs background jobs running on your server. Open any user in the admin and their sign-in history is listed below their details. Filtered results or the whole list download as a spreadsheet file.

## What it does

Login Audit records successful logins, failed attempts for existing accounts, logouts, other-device logouts, device details, and recent activity. It can flag suspicious patterns, notify the affected user and an admin notification group, and expose a read-only security summary on user records.

## Setup requirements

Run the package and settings migrations, then keep Laravel's scheduler running. The package schedules `authentication-log:purge` daily, without overlapping and on one server. A successful run stores **Last purged at** in Login Audit settings; check that value and Diagnostics rather than assuming retention is active.

Keep a queue worker running when login notifications are enabled. The affected user's new-device, failed-login, and suspicious-activity notifications implement queued delivery through the channels defined by that user model. Admin alerts are separate persistent Filament broadcast/database notifications. Configure recipients in the `login_audit_security_alerts` admin notification group; its default recipients are global administrators and the configured super-admin role.

Set a stable `CAPELL_LOGIN_AUDIT_HASH_SECRET` before collecting data. It falls back to `APP_KEY`. To change the secret, follow [rotating the hash secret](settings-and-ip-resolution.md#rotating-the-hash-secret): list the old value in `CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS` so retained records keep matching until retention removes them.

## Configure collection and alerts

Open **Login Audit** under package settings. Important controls are:

- **Show login audits** controls whether the admin surface is shown; it does not disable authentication-event capture.
- **Track user IP addresses** stores or omits the keyed IP fingerprint. Plaintext IP addresses are removed, but user agent, device name/ID, timestamps, status, suspicious reason, and optional location remain.
- **Track admin activity** updates the last-activity time for matching sessions. Disabling it does not stop login, failure, or logout records.
- **Retention days** controls the daily vendor purge; new settings default to 90 days and are clamped to at least one day.
- Suspicious detection can flag repeated failures, a success after recent failures from the same device, rapid country changes when location data exists, and optionally logins outside the configured usual hours. The admin form exposes the failed-attempt threshold/window and the unusual-time toggle; the remaining windows/hours come from deployment config.

With a failed-attempt threshold of **5** and a window of **60 minutes**, attempts one to four remain ordinary failed records. The exact fifth record is processed after its database transaction commits, is marked suspicious, and produces one configured suspicious-login admin alert. Processing is keyed to that created record rather than a later row for the same account.

Enabling a new-device, failed-login, or suspicious-login alert updates both the affected-user notification and the admin alert of that type. Geo-location lookup is off by default and is used only when the host supplies the optional geo-IP integration.

## Review and export access

Go to **Users > Access Logs** to review a labelled access status, the actor, the time, device or browser context, whether the session is still active, and any suspicious finding, with optional user-agent, fingerprint, trusted, activity, and location columns. **Inspect** on a row discloses the full IP fingerprint with a copy action alongside the user agent, location, trusted state, activity and logout times, and decoded suspicious findings. Filters cover access status, suspicion, active or ended sessions, date range, and trusted state. These fields report recorded state; this package's table does not provide an action to trust a device, revoke a session, or force a logout.

For an investigation, follow the alert to detection evidence, filter Access Logs to the matching status and time range, locate the notified record ID, and compare the surrounding account, device, fingerprint, and location history. Confirm the activity with the account owner and record any response in your organisation's incident system; Login Audit provides the evidence trail, not case management.

When the user-resource bridge is enabled in both Admin and Login Audit settings, a user's edit page shows recent login/failure/device/session counts and a read-only authentication history. The **active sessions** number means successful rows without a logout timestamp; it is not proof that the underlying session is still usable.

**Export these results** streams the current filtered and searched query across all matching pages, with a matching-count confirmation. **Export complete log** explicitly ignores those table filters; the selected-user relation manager retains its user scope for both exports. It includes actor IDs/name, IP fingerprint, full user agent, device/trust state, timestamps, cleared state, and suspicious reason. Formula-like cells are neutralised, but the file remains sensitive and is not site-filtered.

## Access, privacy, and retention

Access Logs require a global administrator and `View:LoginAudit` (or its view-any equivalent). Site-assigned administrators cannot use this resource, because authentication history spans the installation rather than a site.

The table is read-only through the admin, but it contains account identifiers, browser/device data, behavioural timestamps, optional location, and security findings in plaintext. IP and user-agent fingerprints use keyed HMACs rather than reversible encryption. Limit exports and notification recipients, and include queued mail, notification tables, logs, and backups in the retention review.

When Privacy Centre is installed, Login Audit contributes a subject export that omits internal IDs and fingerprints, and an eraser that deletes all audit rows for that subject. The daily retention task deletes old audit rows; it does not remove exported CSV files, delivered notifications, or backups.

## Unusual-time policy

Before enabling **Check Unusual Login Times**, read the effective whole-hour ranges and comparison timezone shown beside it. Each configured hour includes its final minute: the default 09 through 17 includes 17:59 and excludes 18:00. A developer changes `login-audit.suspicious.usual_hours` and `login-audit.suspicious.timezone`; an unset timezone preserves the application timezone. Named timezones follow daylight-saving changes. For example, 08:30 UTC is 09:30 in Europe/London during summer and 08:30 there during winter. Enabling the check does not change alert permissions.

---

For how to use Login Audit, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
