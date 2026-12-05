<?php

declare(strict_types=1);

return [
    'description' => 'Login Audit records login, failed login, logout, and admin/user activity metadata for Capell users.',
    'health' => [
        'user_model' => [
            'label' => 'Login Audit: user model records authentication events',
            'ready' => 'Sign-ins and failed attempts are recorded for the configured user model.',
            'not_ready' => 'The configured user model is not an Eloquent model, so sign-ins and failed attempts cannot be recorded for it.',
            'remediation' => 'Set auth.providers.users.model to an Eloquent user model, then verify a sign-in and a failed password attempt for an existing account.',
        ],
        'capture_configuration' => [
            'label' => 'Login Audit: capture settings valid',
            'ready' => 'Vendor authentication-log capture is configured to write into the Login Audit table.',
            'not_ready' => 'Vendor authentication-log capture is not configured for the Login Audit table.',
            'remediation' => 'Ensure LoginAuditServiceProvider maps authentication-log.table_name and listener configuration from login-audit.php.',
        ],
        'hash_secret_rotation' => [
            'label' => 'Login Audit: hash secret rotation',
            'none' => 'No previous hash secret is configured.',
            'in_use' => 'Previous hash secrets configured: :count. Retained rows that may still depend on them: :rows; the retention purge should remove the last by :date.',
            'removable' => 'Previous hash secrets configured: :count. No retained rows depend on them any more.',
            'remediation' => 'Run php artisan login-audit:hash-secrets. Once it reports that the previous secrets can be removed, delete CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS and rebuild the config cache.',
            'missing_secret' => 'No login audit hash secret is set: neither CAPELL_LOGIN_AUDIT_HASH_SECRET nor APP_KEY has a value, so sign-in events cannot be recorded.',
            'missing_secret_remediation' => 'Set CAPELL_LOGIN_AUDIT_HASH_SECRET (or APP_KEY) and rebuild the config cache.',
        ],
    ],
    'hash_secrets' => [
        'app_key_fallback' => 'The hash secret falls back to APP_KEY: rotating APP_KEY rotates it too, so keep the old APP_KEY in APP_PREVIOUS_KEYS or CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS until no row depends on it.',
        'not_migrated' => 'The login audit table has no hash_key_id column yet. Run the migrations before checking hash secret rotation.',
        'previous_count' => 'Previous hash secrets configured: :count',
        'rows_under_previous' => 'Rows written under a previous secret: :count',
        'rows_unknown' => 'Rows written before key identifiers were recorded (secret unknown): :count',
        'none_configured' => 'No previous hash secret is configured; nothing to remove.',
        'removable' => 'No retained row depends on a previous hash secret. Remove CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS (and any old APP_KEY kept only for this) and rebuild the config cache.',
        'still_needed' => 'Keep the previous hash secrets. Retained rows that may depend on them: :rows. With :days-day retention the purge should remove the last by :date; run this command again then.',
    ],
];
