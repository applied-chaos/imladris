<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Models\Principal;
use App\Records\StaleRecord;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Proposing, accepting and rejecting changes to Reference Data. */
final class ReferenceReview
{
    public function __construct(private readonly ReferenceItems $items) {}

    public function proposeCreate(NewReference $new, Principal $proposer): ReferenceProposal
    {
        return ReferenceProposal::query()->create([
            'action' => ProposalAction::Create,
            'payload' => $new->toArray(),
            'state' => ProposalState::Proposed,
            'reason' => '',
            'proposed_by' => $proposer->id,
            'author_id' => $proposer->id,
        ]);
    }

    public function proposeEdit(ReferenceItem $item, ReferencePatch $patch, Principal $proposer): ReferenceProposal
    {
        ReferenceAttributes::assertFit($item->kind, $patch->attributes, 'edit.attributes');

        return ReferenceProposal::query()->create([
            'action' => ProposalAction::Edit,
            'reference_id' => $item->id,
            'payload' => $patch->toArray(),
            'state' => ProposalState::Proposed,
            'reason' => '',
            'proposed_by' => $proposer->id,
            'author_id' => $proposer->id,
        ]);
    }

    /** @throws StaleRecord when the proposal was reviewed already */
    public function accept(string $id, Principal $reviewer): ReferenceProposal
    {
        return DB::transaction(function () use ($id, $reviewer): ReferenceProposal {
            $proposal = $this->lockOpen($id);
            $resultId = null;
            if ($proposal->action === ProposalAction::Create) {
                $resultId = $this->items->create(NewReference::parse($proposal->payload), $reviewer)->id;
            } else {
                $item = $proposal->reference ?? throw new NotFoundHttpException('Reference Data not found');
                $this->items->change($item, $item->version, ReferencePatch::parse($proposal->payload), $reviewer);
            }

            return $this->close($proposal, $reviewer, ProposalState::Accepted, ['result_id' => $resultId]);
        });
    }

    /** @throws StaleRecord when the proposal was reviewed already */
    public function reject(string $id, string $reason, Principal $reviewer): ReferenceProposal
    {
        return DB::transaction(fn (): ReferenceProposal => $this->close($this->lockOpen($id), $reviewer, ProposalState::Rejected, ['reason' => $reason]));
    }

    private function lockOpen(string $id): ReferenceProposal
    {
        $proposal = ReferenceProposal::query()->whereKey($id)->lockForUpdate()->first()
            ?? throw new NotFoundHttpException('Proposal not found');
        if ($proposal->state !== ProposalState::Proposed) {
            throw new StaleRecord($proposal);
        }

        return $proposal;
    }

    /** @param array<string, mixed> $extra */
    private function close(ReferenceProposal $proposal, Principal $reviewer, ProposalState $state, array $extra): ReferenceProposal
    {
        return $proposal->change($proposal->version, [
            ...$extra,
            'state' => $state,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => Date::now(),
        ], $reviewer);
    }
}
