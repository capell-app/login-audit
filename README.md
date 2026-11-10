# Login Audit

<!-- prettier-ignore-start -->

## What It Does

Login Audit records authentication activity, detects suspicious sign-ins, and applies configurable retention and IP-address handling.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/extensions/login-audit).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/extensions/login-audit).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.72`, `capell-app/core ^1.0.76`, `rappasoft/laravel-authentication-log ^6.0|^5.0 || dev-main`, `tapp/filament-authentication-log ^4.0|^5.0`.
- **Install:** `composer require capell-app/login-audit`.

Admins can filter and export login records, inspect recent activity, and receive alerts for configured suspicious-login conditions.

## Who It Is For

**For developers:** Authentication events record exact audit rows; an after-commit observer delegates each created identity to focused detection and alert Actions. Privacy export, erasure, and retention also remain Action-owned.

**For teams:** Operators get an evidence trail for account access and a practical way to investigate unusual sign-in activity.

## Quick Start

1. Install the package: `composer require capell-app/login-audit`.
2. Open the package admin surface at `/admin/login-audit/login-audits` and confirm Login Audit is available.

## Configure

- **Configuration files:** `config/login-audit.php`.
- **Admin settings:** `Capell\LoginAudit\Settings\LoginAuditSettings`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.72`, `capell-app/core ^1.0.76`.
- Run migrations before opening package resources or public routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `authentication-log:purge (daily; package registered)`.

## Screens And Workflow

![Authentication logs admin index](docs/screenshots/login-audits-admin-index.png)

![Authentication log table filters](docs/screenshots/login-audit-table-filters.png)

- Authentication logs admin index (admin).
- Authentication log table filters (admin).
- Dashboard widget (admin).
- Authentication log settings screen (admin).
- User edit access summary (admin).
- User authentication logs relation manager (admin).
- Authentication logs admin index with admin sidebar menu open (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`.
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

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/login-audit.php`](config/login-audit.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Password Policy](../password-policy/README.md), [Privacy Centre](../privacy-center/README.md), [Diagnostics](../diagnostics/README.md), [Access Gate](../access-gate/README.md).

<!-- prettier-ignore-end -->
