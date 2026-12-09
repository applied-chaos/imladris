<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * MFA is the identity provider's job (ADR 0043): this only checks what the provider reports. Each configured claim must
 * be met: `amr` by any one listed method, `acr` by any one listed level. Other providers report no such claims, so
 * the requirement covers OIDC sign-ins only.
 */
final readonly class MfaPolicy
{
    /**
     * @param  list<string>  $amr
     * @param  list<string>  $acr
     */
    public function __construct(private array $amr, private array $acr) {}

    public static function fromConfig(): self
    {
        $strings = static fn (string $key): array => array_values(array_filter(config()->array($key), is_string(...)));

        return new self($strings('oidc.required_amr'), $strings('oidc.required_acr'));
    }

    /** @throws MfaRequired */
    public function check(ProviderIdentity $identity): void
    {
        if ($identity->provider !== 'oidc') {
            return;
        }

        $assurance = $identity->assurance ?? new Assurance;
        $unmet = [];
        if ($this->amr !== [] && array_intersect($this->amr, $assurance->methods) === []) {
            $unmet[] = 'a sign-in method (amr) of '.implode(', ', $this->amr);
        }
        if ($this->acr !== [] && ($assurance->level === null || ! in_array($assurance->level, $this->acr, true))) {
            $unmet[] = 'an assurance level (acr) of '.implode(', ', $this->acr);
        }

        if ($unmet !== []) {
            throw new MfaRequired('Your identity provider did not report '.implode(' and ', $unmet).'.');
        }
    }
}
