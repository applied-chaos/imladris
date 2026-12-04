<?php

declare(strict_types=1);

$list = static fn (string $name): array => array_values(array_filter(array_map('trim', explode(',', (string) env($name, '')))));

return [
    // Ordered; the first is the primary provider (plain username allowlist entries match it only, ADR 0025).
    'providers' => array_map('strtolower', $list('AUTH_PROVIDERS') ?: ['oidc']),

    // Always apply on top of the entries Admins manage in Settings: the break-glass way in.
    'allowlist' => $list('AUTH_ALLOWLIST'),
    'admins' => $list('AUTH_ADMINS'),

    // Button labels on the login page; any provider not named here shows its name.
    'labels' => [
        'oidc' => env('OIDC_LABEL', 'your identity provider'),
        'github' => 'GitHub',
        'gitlab' => 'GitLab',
        'google' => 'Google',
        'bitbucket' => 'Bitbucket',
        'slack' => 'Slack',
        'linkedin-openid' => 'LinkedIn',
        'x' => 'X',
        'facebook' => 'Facebook',
    ],
];
