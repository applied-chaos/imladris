<?php

declare(strict_types=1);

namespace App\Auth;

/** How the identity provider says the person authenticated: the OIDC `amr` methods and the `acr` level, as reported. */
final readonly class Assurance
{
    /** @param list<string> $methods */
    public function __construct(public array $methods = [], public ?string $level = null) {}

    /**
     * @param  array<mixed>  $claims
     */
    public static function fromClaims(array $claims): self
    {
        $amr = $claims['amr'] ?? [];
        $acr = $claims['acr'] ?? null;

        return new self(
            is_array($amr) ? array_values(array_filter($amr, is_string(...))) : [],
            is_string($acr) && $acr !== '' ? $acr : null,
        );
    }
}
