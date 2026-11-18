<?php

declare(strict_types=1);

return [
    'description' => 'Login Audit records login, failed login, logout, and admin/user activity metadata for Capell users.',
    'health' => [
        'user_model' => [
            'label' => 'Login Audit: user model records authentication events',
            'ready' => 'The configured user model includes authentication logging.',
            'not_ready' => 'The configured user model does not record sign-ins or failed attempts.',
            'remediation' => 'Add Rappasoft\\LaravelAuthenticationLog\\Traits\\AuthenticationLoggable to the configured User model, then verify a sign-in and a failed password attempt for an existing account.',
        ],
        'capture_configuration' => [
            'label' => 'Login Audit: capture settings valid',
            'ready' => 'Vendor authentication-log capture is configured to write into the Login Audit table.',
            'not_ready' => 'Vendor authentication-log capture is not configured for the Login Audit table.',
            'remediation' => 'Ensure LoginAuditServiceProvider maps authentication-log.table_name and listener configuration from login-audit.php.',
        ],
    ],
];
