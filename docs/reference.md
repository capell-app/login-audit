# Login Audit reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/login-audit`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Login Audit is an **Available** Capell package in the **Capell Security & Compliance** product group. It ships as `capell-app/login-audit` and extends these surfaces: admin.

- Status: Available
- Tier: free
- Bundle: security-compliance
- Composer package: `capell-app/login-audit`
- Namespace: `Capell\LoginAudit`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\LoginAudit\Providers\MigrationMetadataServiceProvider`
- `Capell\LoginAudit\Providers\LoginAuditServiceProvider`
- `Capell\LoginAudit\Providers\AdminServiceProvider`

### Config files

- `packages/login-audit/config/login-audit.php`

### Migrations

- `packages/login-audit/database/migrations/2026_05_10_190857_01_create_login_audit_table.php`
- `packages/login-audit/database/migrations/2026_07_09_000001_add_activity_lookup_hashes_to_login_audit_table.php`
- `packages/login-audit/database/migrations/2026_07_10_000001_drop_plaintext_ip_from_login_audit_table.php`
- `packages/login-audit/database/migrations/2026_08_12_000001_repair_legacy_login_audit_schema.php`
- `packages/login-audit/database/migrations/2026_11_14_000001_allow_actorless_login_audit_rows.php`
- `packages/login-audit/database/migrations/2026_11_23_000001_add_hash_key_id_to_login_audit_table.php`
- `packages/login-audit/database/migrations/2026_12_06_000001_shorten_prefixed_login_audit_index_names.php`
- `packages/login-audit/database/migrations/2026_12_30_000010_index_the_columns_login_audit_looks_up.php`

### Settings migrations

- `packages/login-audit/database/settings/2026_05_10_190858_01_add_login_audit_settings.php`
- `packages/login-audit/database/settings/2026_06_06_000001_add_login_audit_suspicious_detection_settings.php`
- `packages/login-audit/database/settings/2026_06_06_000002_add_login_audit_alert_settings.php`
- `packages/login-audit/database/settings/2026_06_06_000003_add_login_audit_geo_location_setting.php`
- `packages/login-audit/database/settings/2026_08_05_000001_add_two_factor_reset_setting.php`
- `packages/login-audit/database/settings/2026_12_10_000001_delete_login_audit_single_value_settings.php`

### Settings classes

- `LoginAuditSettings`

### Models

- `LoginAudit`

### Filament classes

- `LoginHistoryAction`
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

- `FailedLoginListener`
- `LoginListener`
- `LogoutListener`
- `OtherDeviceLogoutListener`
- `UnknownAccountFailedLoginListener`

### Actions

- `ApplyLoginAuditSettingsAction`
- `BuildLoginAuditPrivacyExportAction`
- `BuildLoginAuditsCsvAction`
- `BuildLoginAuditsQueryAction`
- `DetectSuspiciousLoginAction`
- `EraseLoginAuditPrivacyDataAction`
- `InspectLoginAuditHashSecretsAction`
- `ProcessCreatedLoginAuditAction`
- `RecordFailedLoginAction`
- `RecordLoginAuditPurgeAction`
- `RecordSuccessfulLoginAction`
- `RecordUnknownAccountLoginAttemptAction`
- `ResolveLoginAuditIpAddressAction`
- `ResolveLoginAuditLocationAction`
- `ResolveLoginDeviceAction`
- `ResolveUnusualLoginPolicyAction`
- `SendLoginAuditAdminAlertAction`
- `SendLoginAuditUserNotificationAction`
- `ShouldTrackAdminActivityAction`
- `ShouldTrackUserIpAddressesAction`
- `SummariseLoginAuditUserAgentAction`
- `UpdateLastSeenForActorAction`
- `UpdateLoginAuditActivityAction`

### Data objects

- `LoginAuditEventData`
- `LoginAuditHashSecretStatusData`
- `LoginAuditRecordIdentityData`
- `LoginDeviceData`
- `ProcessedLoginAuditData`
- `UnusualLoginPolicyData`

### Command signatures

- `login-audit:hash-secrets`

### Manifest action API

- `applyLoginAuditSettings: Capell\LoginAudit\Actions\ApplyLoginAuditSettingsAction`
- `buildLoginAuditsCsv: Capell\LoginAudit\Actions\BuildLoginAuditsCsvAction`
- `buildLoginAuditsQuery: Capell\LoginAudit\Actions\BuildLoginAuditsQueryAction`
- `detectSuspiciousLogin: Capell\LoginAudit\Actions\DetectSuspiciousLoginAction`
- `inspectLoginAuditHashSecrets: Capell\LoginAudit\Actions\InspectLoginAuditHashSecretsAction`
- `recordLoginAuditPurge: Capell\LoginAudit\Actions\RecordLoginAuditPurgeAction`
- `resolveLoginAuditIpAddress: Capell\LoginAudit\Actions\ResolveLoginAuditIpAddressAction`
- `sendLoginAuditAdminAlert: Capell\LoginAudit\Actions\SendLoginAuditAdminAlertAction`
- `shouldTrackAdminActivity: Capell\LoginAudit\Actions\ShouldTrackAdminActivityAction`
- `shouldTrackUserIpAddresses: Capell\LoginAudit\Actions\ShouldTrackUserIpAddressesAction`
- `updateLastSeenForActor: Capell\LoginAudit\Actions\UpdateLastSeenForActorAction`

### Scheduled commands

- `authentication-log:purge (daily; package registered)`

### Console command classes

- `LoginAuditHashSecretsCommand`

### Manifest contributions

- `admin-resource: Capell\LoginAudit\Manifest\LoginAuditAdminResourcesContribution`
- `console-command: Capell\LoginAudit\Manifest\LoginAuditConsoleCommandsContribution`
- `dashboard-widget: Capell\LoginAudit\Manifest\LoginAuditDashboardFilamentWidgetContribution`
- `health-check: Capell\LoginAudit\Manifest\LoginAuditHealthContribution`
- `model: Capell\LoginAudit\Manifest\LoginAuditModelsContribution`
- `permission: Capell\LoginAudit\Manifest\LoginAuditPermissionsContribution`
- `scheduled-job: Capell\LoginAudit\Manifest\LoginAuditPurgeScheduleContribution`
- `setting: Capell\LoginAudit\Manifest\LoginAuditSettingsContribution`

### Health checks

- `Capell\LoginAudit\Health\LoginAuditHealthCheck`

### Blade views

- `packages/login-audit/resources/views/mail/new-device.blade.php`


## Data Model

- Required tables: `login_audit`.
- Models: `LoginAudit`.
- Migration files: `2026_05_10_190857_01_create_login_audit_table.php`, `2026_07_09_000001_add_activity_lookup_hashes_to_login_audit_table.php`, `2026_07_10_000001_drop_plaintext_ip_from_login_audit_table.php`, `2026_08_12_000001_repair_legacy_login_audit_schema.php`, `2026_11_14_000001_allow_actorless_login_audit_rows.php`, `2026_11_23_000001_add_hash_key_id_to_login_audit_table.php`, `2026_12_06_000001_shorten_prefixed_login_audit_index_names.php`, `2026_12_30_000010_index_the_columns_login_audit_looks_up.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: retention is scheduled through `authentication-log:purge` (daily; registered by the package provider).

<!-- prettier-ignore-end -->
