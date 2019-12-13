# Login Audit

<!-- prettier-ignore-start -->

## What This Plugin Adds

Login Audit is an **Available**, **Schema-owning** Capell package in the **Capell Security & Compliance** product group. It ships as `capell-app/login-audit` and extends these surfaces: admin.

Login Audit records authentication activity, detects suspicious sign-ins, and applies configurable retention and IP-address handling.

Admins can filter and export login records, inspect recent activity, and receive alerts for configured suspicious-login conditions.

Evidence: [`src/Actions/DetectSuspiciousLoginAction.php`](src/Actions/DetectSuspiciousLoginAction.php), [`src/Actions/ProcessCreatedLoginAuditAction.php`](src/Actions/ProcessCreatedLoginAuditAction.php), [`src/Actions/ResolveLoginAuditIpAddressAction.php`](src/Actions/ResolveLoginAuditIpAddressAction.php), [`tests/Feature/Auth/LoginAuditAuthEventsTest.php`](tests/Feature/Auth/LoginAuditAuthEventsTest.php), [`tests/Feature/Auth/ProcessCreatedLoginAuditTest.php`](tests/Feature/Auth/ProcessCreatedLoginAuditTest.php), [`tests/Feature/Settings/LoginAuditSettingsTest.php`](tests/Feature/Settings/LoginAuditSettingsTest.php), [`src/Actions/BuildLoginAuditsQueryAction.php`](src/Actions/BuildLoginAuditsQueryAction.php), [`src/Actions/BuildLoginAuditsCsvAction.php`](src/Actions/BuildLoginAuditsCsvAction.php), [`src/Actions/SendLoginAuditAdminAlertAction.php`](src/Actions/SendLoginAuditAdminAlertAction.php), [`tests/Feature/Filament/LoginAuditsTableTest.php`](tests/Feature/Filament/LoginAuditsTableTest.php).

Status details:

- Status: Available
- Tier: premium
- Bundle: security-compliance
- Composer package: `capell-app/login-audit`
- Namespace: `Capell\LoginAudit`
- Theme key: not applicable

## Why It Matters

**For developers:** Authentication events record exact audit rows; an after-commit observer delegates each created identity to focused detection and alert Actions. Privacy export, erasure, and retention also remain Action-owned.

**For teams:** Operators get an evidence trail for account access and a practical way to investigate unusual sign-in activity.

Evidence: [`src/Providers/LoginAuditServiceProvider.php`](src/Providers/LoginAuditServiceProvider.php), [`src/Actions/ProcessCreatedLoginAuditAction.php`](src/Actions/ProcessCreatedLoginAuditAction.php), [`src/Actions/BuildLoginAuditPrivacyExportAction.php`](src/Actions/BuildLoginAuditPrivacyExportAction.php), [`src/Actions/EraseLoginAuditPrivacyDataAction.php`](src/Actions/EraseLoginAuditPrivacyDataAction.php), [`tests/Feature/LoginAuditPrivacyContributorTest.php`](tests/Feature/LoginAuditPrivacyContributorTest.php), [`tests/Feature/Auth/ProcessCreatedLoginAuditTest.php`](tests/Feature/Auth/ProcessCreatedLoginAuditTest.php), [`docs/overview.admin.md`](docs/overview.admin.md), [`src/Actions/DetectSuspiciousLoginAction.php`](src/Actions/DetectSuspiciousLoginAction.php), [`tests/Unit/LoginAuditFilamentCoverageTest.php`](tests/Unit/LoginAuditFilamentCoverageTest.php).

## Screens And Workflow

Screenshot contract: `docs/screenshots.json`.

![Authentication logs admin index](docs/screenshots/login-audits-admin-index.png)

![Authentication log table filters](docs/screenshots/login-audit-table-filters.png)

- Authentication logs admin index (admin, required authentic evidence).
- Authentication log table filters (admin, required evidence).
- Dashboard widget (admin, required evidence).
- Authentication log settings screen (admin, required evidence).
- User edit access summary (frontend, required evidence).
- User authentication logs relation manager (frontend, required evidence).
- Authentication logs admin index with admin sidebar menu open (admin, supplementary evidence).

## Technical Shape

### Service providers

- `Capell\LoginAudit\Providers\LoginAuditServiceProvider`
- `Capell\LoginAudit\Providers\AdminServiceProvider`

### Config files

- `packages/login-audit/config/login-audit.php`

### Migrations

- `packages/login-audit/database/migrations/2026_05_10_190857_01_create_login_audit_table.php`
- `packages/login-audit/database/migrations/2026_07_09_000001_add_activity_lookup_hashes_to_login_audit_table.php`
- `packages/login-audit/database/migrations/2026_07_10_000001_drop_plaintext_ip_from_login_audit_table.php`
- `packages/login-audit/database/migrations/2026_08_12_000001_repair_legacy_login_audit_schema.php`

### Settings migrations

- `packages/login-audit/database/settings/2026_05_10_190858_01_add_login_audit_settings.php`
- `packages/login-audit/database/settings/2026_06_06_000001_add_login_audit_suspicious_detection_settings.php`
- `packages/login-audit/database/settings/2026_06_06_000002_add_login_audit_alert_settings.php`
- `packages/login-audit/database/settings/2026_06_06_000003_add_login_audit_geo_location_setting.php`
- `packages/login-audit/database/settings/2026_08_05_000001_add_two_factor_reset_setting.php`

### Settings classes

- `LoginAuditSettings`

### Models

- `LoginAudit`

### Filament classes

- `LoginAuditAdminPanelExtender`
- `LoginAuditResource`
- `LoginAuditInfolist`
- `LoginAuditsTable`
- `LoginAuditsRelationManager`
- `LoginAuditDashboardSettingsContributor`
- `LoginAuditSettingsSchema`
- `LoginAuditsFilamentWidget`

### Policies

- `LoginAuditPolicy`

### Listeners

- `LogoutListener`
- `OtherDeviceLogoutListener`

### Actions

- `ApplyLoginAuditSettingsAction`
- `BuildLoginAuditPrivacyExportAction`
- `BuildLoginAuditsCsvAction`
- `BuildLoginAuditsQueryAction`
- `DetectSuspiciousLoginAction`
- `EraseLoginAuditPrivacyDataAction`
- `ProcessCreatedLoginAuditAction`
- `RecordLoginAuditPurgeAction`
- `ResolveLoginAuditIpAddressAction`
- `SendLoginAuditAdminAlertAction`
- `ShouldTrackAdminActivityAction`
- `ShouldTrackUserIpAddressesAction`
- `UpdateLastSeenForActorAction`

### Data objects

- `LoginAuditEventData`
- `LoginAuditRecordIdentityData`
- `ProcessedLoginAuditData`

### Manifest action API

- `applyLoginAuditSettings: Capell\LoginAudit\Actions\ApplyLoginAuditSettingsAction`
- `buildLoginAuditsCsv: Capell\LoginAudit\Actions\BuildLoginAuditsCsvAction`
- `buildLoginAuditsQuery: Capell\LoginAudit\Actions\BuildLoginAuditsQueryAction`
- `detectSuspiciousLogin: Capell\LoginAudit\Actions\DetectSuspiciousLoginAction`
- `recordLoginAuditPurge: Capell\LoginAudit\Actions\RecordLoginAuditPurgeAction`
- `resolveLoginAuditIpAddress: Capell\LoginAudit\Actions\ResolveLoginAuditIpAddressAction`
- `sendLoginAuditAdminAlert: Capell\LoginAudit\Actions\SendLoginAuditAdminAlertAction`
- `shouldTrackAdminActivity: Capell\LoginAudit\Actions\ShouldTrackAdminActivityAction`
- `shouldTrackUserIpAddresses: Capell\LoginAudit\Actions\ShouldTrackUserIpAddressesAction`
- `updateLastSeenForActor: Capell\LoginAudit\Actions\UpdateLastSeenForActorAction`

### Scheduled commands

- `authentication-log:purge (daily; package registered)`

### Manifest contributions

- `admin-resource: Capell\LoginAudit\Manifest\LoginAuditAdminResourcesContribution`
- `dashboard-widget: Capell\LoginAudit\Manifest\LoginAuditDashboardFilamentWidgetContribution`
- `health-check: Capell\LoginAudit\Manifest\LoginAuditHealthContribution`
- `model: Capell\LoginAudit\Manifest\LoginAuditModelsContribution`
- `permission: Capell\LoginAudit\Manifest\LoginAuditPermissionsContribution`
- `scheduled-job: Capell\LoginAudit\Manifest\LoginAuditPurgeScheduleContribution`
- `setting: Capell\LoginAudit\Manifest\LoginAuditSettingsContribution`

### Health checks

- `Capell\LoginAudit\Health\LoginAuditHealthCheck`


## Data Model

- Required tables: `login_audit`.
- Models: `LoginAudit`.
- Migration files: `2026_05_10_190857_01_create_login_audit_table.php`, `2026_07_09_000001_add_activity_lookup_hashes_to_login_audit_table.php`, `2026_07_10_000001_drop_plaintext_ip_from_login_audit_table.php`, `2026_08_12_000001_repair_legacy_login_audit_schema.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: retention is scheduled through `authentication-log:purge` (daily; registered by the package provider).

## Install Impact

- Required packages: `capell-app/admin`.
- Admin navigation: declares `admin-resource: LoginAuditAdminResourcesContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `dashboard-widget: LoginAuditDashboardFilamentWidgetContribution`.
- Permissions: `View:LoginAudit`, `Approve:TwoFactorReset`; access also governed by package policies: `LoginAuditPolicy`.
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/login-audit.php`.
- Settings: `Capell\LoginAudit\Settings\LoginAuditSettings`.
- Queues or schedules: scheduled commands `authentication-log:purge (daily; package registered)`.
- Cache tags: none declared.
- Commands: none declared.

## Common Pitfalls

- Keep required Capell packages on compatible v4 releases: `capell-app/admin`.
- Run migrations before opening package resources or public routes.
- Review package configuration before production-like verification: `config/login-audit.php`, `Capell\LoginAudit\Settings\LoginAuditSettings`.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `authentication-log:purge (daily; package registered)`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |

## Quick Start

1. Install the package: `composer require capell-app/login-audit`.
2. Open the package admin surface at `/login-audit/login-audits` and confirm Login Audit is available.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/login-audit.php`](config/login-audit.php).
- [Troubleshooting](#troubleshooting)
- [Screenshot contract](docs/screenshots.json)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Password Policy](../password-policy/README.md), [Privacy Center](../privacy-center/README.md), [Diagnostics](../diagnostics/README.md), [Access Gate](../access-gate/README.md).
- Focused tests: `vendor/bin/pest packages/login-audit/tests --configuration=phpunit.xml`.

<!-- prettier-ignore-end -->
