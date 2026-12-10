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

    // Optional MFA check (ADR 0043). The identity provider runs the second factor; when it reports `amr` or `acr`
    // in the ID token, sign-in can require them. Comma-separated; empty means no check. `amr` is met by any one
    // listed method (for example mfa,otp,hwk), `acr` by any one listed level; both must be met when both are set.
    'required_amr' => array_values(array_filter(array_map('trim', explode(',', (string) env('OIDC_REQUIRED_AMR', ''))))),
    'required_acr' => array_values(array_filter(array_map('trim', explode(',', (string) env('OIDC_REQUIRED_ACR', ''))))),

    'session' => [
        // Idle expiry is session.lifetime (minutes); absolute expiry and the group re-read are here.
        'absolute_minutes' => (int) env('OIDC_SESSION_ABSOLUTE_MINUTES', 1440),
        'recheck_minutes' => (int) env('OIDC_RECHECK_MINUTES', 15),
    ],
];
