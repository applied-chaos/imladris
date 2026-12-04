<?php

declare(strict_types=1);

namespace App\Auth;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The providers named in AUTH_PROVIDERS, in order; the first is the primary (ADR 0025). */
final class SignInProviders
{
    /**
     * Enabled and configured providers.
     *
     * @return list<string>
     */
    public function enabled(): array
    {
        $names = [];
        foreach (config()->array('signin.providers') as $name) {
            if (is_string($name) && self::configured($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    public function primary(): ?string
    {
        $names = config()->array('signin.providers');

        return is_string($names[0] ?? null) ? $names[0] : null;
    }

    /** @throws NotFoundHttpException for a provider that is unknown, disabled or not configured */
    public function get(string $name): SignInProvider
    {
        if (! in_array($name, $this->enabled(), true)) {
            throw new NotFoundHttpException;
        }

        return match ($name) {
            'oidc' => new OidcSignIn,
            'github' => new GithubSignIn,
            default => new SocialiteSignIn($name),
        };
    }

    public function label(string $name): string
    {
        $label = config('signin.labels.'.$name);

        return is_string($label) && $label !== '' ? $label : $name;
    }

    public static function redirectUrl(string $name): string
    {
        $redirect = config()->string('services.'.$name.'.redirect', '/auth/'.$name.'/callback');

        return str_starts_with($redirect, '/') ? rtrim(config()->string('app.url'), '/').$redirect : $redirect;
    }

    private static function configured(string $name): bool
    {
        $clientId = config($name === 'oidc' ? 'oidc.client_id' : 'services.'.$name.'.client_id');

        return is_string($clientId) && $clientId !== '';
    }
}
