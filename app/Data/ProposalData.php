<?php

declare(strict_types=1);

namespace App\Data;

use App\ReferenceData\ProposalAction;
use App\ReferenceData\ProposalState;
use App\ReferenceData\ReferenceProposal;
use App\ReferenceData\RefKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ProposalData extends Data
{
    /** @param array<string, mixed> $change */
    public function __construct(
        public string $id,
        public ProposalAction $action,
        public ProposalState $state,
        public RefKind $kind,
        public string $name,
        public ?string $reference,
        #[LiteralTypeScriptType('Record<string, unknown>')]
        public array $change,
        public string $proposed_by,
        public string $proposed_at,
        public ?string $reviewed_by,
        public string $reason,
        public int $version,
    ) {}

    public static function fromProposal(ReferenceProposal $proposal): self
    {
        $target = $proposal->result ?? $proposal->reference;
        $kind = $target->kind ?? RefKind::from(is_string($proposal->payload['kind'] ?? null) ? $proposal->payload['kind'] : '');
        $name = $target->name ?? (is_string($proposal->payload['name'] ?? null) ? $proposal->payload['name'] : '');

        return new self(
            $proposal->id,
            $proposal->action,
            $proposal->state,
            $kind,
            $name,
            $target?->code,
            $proposal->payload,
            $proposal->proposer->username,
            (string) $proposal->created_at?->toIso8601String(),
            $proposal->reviewer?->username,
            $proposal->reason,
            $proposal->version,
        );
    }
}
