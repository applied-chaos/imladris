<?php

declare(strict_types=1);

return [
    'issuer' => env('OIDC_ISSUER'),
    'client_id' => env('OIDC_CLIENT_ID'),
    'client_secret' => env('OIDC_CLIENT_SECRET'),
    'redirect' => env('OIDC_REDIRECT_URI', rtrim((string) env('APP_URL'), '/').'/auth/oidc/callback'),
    'scopes' => array_filter(explode(' ', (string) env('OIDC_SCOPES', 'openid profile email groups offline_access'))),
    'username_claim' => env('OIDC_USERNAME_CLAIM', 'preferred_username'),
    'groups_claim' => env('OIDC_GROUPS_CLAIM', 'groups'),
    'admin_group' => env('OIDC_ADMIN_GROUP', 'imladris-admins'),

    'session' => [
        // Idle expiry is session.lifetime (minutes); absolute expiry and the group re-read are here.
        'absolute_minutes' => (int) env('OIDC_SESSION_ABSOLUTE_MINUTES', 1440),
        'recheck_minutes' => (int) env('OIDC_RECHECK_MINUTES', 15),
    ],
];
