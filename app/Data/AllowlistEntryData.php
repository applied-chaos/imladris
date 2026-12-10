<?php

declare(strict_types=1);

namespace App\Data;

use App\Auth\Allowlist\AllowlistKind;
use App\Auth\Allowlist\AllowlistRule;
use App\Auth\Allowlist\AllowlistSource;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One allowlist entry. `provider` null on a username means the primary provider. Environment entries have no id or version. */
#[TypeScript]
final class AllowlistEntryData extends Data
{
    public function __construct(
        public ?string $id,
        public ?string $reference,
        public AllowlistKind $kind,
        public ?string $provider,
        public string $value,
        public bool $is_admin,
        public AllowlistSource $source,
        public ?int $version,
        public ?string $added_by,
        public ?string $added_at,
    ) {}

    public static function fromRule(AllowlistRule $rule): self
    {
        $entry = $rule->entry;

        return new self(
            $entry?->id,
            $entry?->reference,
            $rule->kind,
            $rule->provider,
            $rule->value,
            $rule->isAdmin,
            $entry === null ? AllowlistSource::Environment : AllowlistSource::Settings,
            $entry?->version,
            $entry?->author?->username,
            $entry?->created_at->toIso8601String(),
        );
    }
}
