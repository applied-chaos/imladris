<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\Verification;
use App\Evidence\VerificationStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `queued` for large items: the outcome appears in the Chain of Custody when the job finishes. */
#[TypeScript]
final class VerificationData extends Data
{
    public function __construct(
        public VerificationStatus $status,
        public ?string $sha256,
        public ?bool $matches,
        public ?string $checked_at,
    ) {}

    public static function complete(Verification $verification): self
    {
        return new self(VerificationStatus::Complete, $verification->sha256, $verification->matches, $verification->checkedAt->toIso8601String());
    }

    public static function queued(): self
    {
        return new self(VerificationStatus::Queued, null, null, null);
    }
}
