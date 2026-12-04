<?php

declare(strict_types=1);

namespace App\Auth\Allowlist;

use App\Auth\ProviderIdentity;

/** One way in: an email, or a username on one provider (ADR 0025). Values are lower case. */
final readonly class AllowlistRule
{
    public function __construct(
        public AllowlistKind $kind,
        public ?string $provider,
        public string $value,
        public bool $isAdmin,
        public ?AllowlistEntry $entry = null,
    ) {}

    /** An environment entry: `a@b.c` is an email, `github:alice` a username on GitHub, `alice` a username on the primary provider. */
    public static function parse(string $text, bool $isAdmin): ?self
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return null;
        }
        if (str_contains($text, '@')) {
            return new self(AllowlistKind::Email, null, $text, $isAdmin);
        }
        $parts = explode(':', $text, 2);

        return count($parts) === 2 && $parts[0] !== '' && $parts[1] !== ''
            ? new self(AllowlistKind::Username, $parts[0], $parts[1], $isAdmin)
            : new self(AllowlistKind::Username, null, $text, $isAdmin);
    }

    /** A plain username belongs to the primary provider only: other providers let anyone register a free name. */
    public function matches(ProviderIdentity $identity, ?string $primary): bool
    {
        return match ($this->kind) {
            AllowlistKind::Email => $identity->verifiedEmail() === $this->value,
            AllowlistKind::Username => $identity->provider === ($this->provider ?? $primary)
                && mb_strtolower($identity->username) === $this->value,
        };
    }

    public function label(): string
    {
        return $this->provider === null ? $this->value : $this->provider.':'.$this->value;
    }
}
