<?php

declare(strict_types=1);

namespace App\Auth;

final readonly class ProviderIdentity
{
    public function __construct(
        public string $provider,
        public string $subject,
        public string $username,
        public string $displayName,
        public ?string $email,
        public bool $emailVerified,
        public bool $adminClaim = false,
        public ?string $refreshToken = null,
        public ?string $avatarUrl = null,
        public ?Assurance $assurance = null,
    ) {}

    /** The email, only when the provider asserted it is verified: the one form that may link or match (ADR 0025). */
    public function verifiedEmail(): ?string
    {
        return $this->emailVerified && $this->email !== null && $this->email !== '' ? mb_strtolower($this->email) : null;
    }
}
