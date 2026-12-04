<?php

declare(strict_types=1);

namespace App\Data;

use App\ReferenceData\NewReference;
use App\ReferenceData\ProposalAction;
use App\ReferenceData\ProposalState;
use App\ReferenceData\ReferenceProposal;
use App\ReferenceData\RefKind;
use LogicException;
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
        $proposed = $target === null && $proposal->action === ProposalAction::Create ? NewReference::parse($proposal->payload) : null;

        return new self(
            $proposal->id,
            $proposal->action,
            $proposal->state,
            $target->kind ?? $proposed->kind ?? throw new LogicException('An edit proposal names no Reference Data'),
            $target->name ?? $proposed->name ?? '',
            $target?->code,
            $proposal->payload,
            $proposal->proposer->username,
            $proposal->created_at->toIso8601String(),
            $proposal->reviewer?->username,
            $proposal->reason,
            $proposal->version,
        );
    }
}
