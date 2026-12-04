<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ProposalData;
use App\Data\StaleProposal;
use App\Http\Requests\ProposeReferenceRequest;
use App\Models\Principal;
use App\Records\StaleRecord;
use App\ReferenceData\NewReference;
use App\ReferenceData\ProposalAction;
use App\ReferenceData\ProposalState;
use App\ReferenceData\ReferenceAccess;
use App\ReferenceData\ReferenceItems;
use App\ReferenceData\ReferencePatch;
use App\ReferenceData\ReferenceProposal;
use App\ReferenceData\ReferenceReview;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ReferenceProposalController extends Controller
{
    public function __construct(private readonly ReferenceReview $review, private readonly ReferenceItems $items) {}

    /**
     * Proposals, newest first. Leads and Admins see all; everyone else their own.
     *
     * @return list<ProposalData>
     */
    #[Response(200, 'Proposals', type: 'list<ProposalData>')]
    public function index(Request $request): array
    {
        $principal = $this->principal($request);
        $request->validate(['state' => ['sometimes', Rule::enum(ProposalState::class)]]);
        $state = $request->enum('state', ProposalState::class);
        $proposals = ReferenceProposal::query()->with(['proposer', 'reviewer', 'reference', 'result'])
            ->when($state !== null, static fn ($q) => $q->where('state', $state))
            ->unless(ReferenceAccess::of($principal)->canEdit, static fn ($q) => $q->where('proposed_by', $principal->id))
            ->latest('created_at')->latest('id')->get();

        return array_values($proposals->map(ProposalData::fromProposal(...))->all());
    }

    /**
     * An Analyst proposes adding or changing an item for a Lead or Admin to review. Leads and Admins change Reference Data directly.
     */
    #[Response(201, 'The proposal', type: 'ProposalData')]
    public function store(ProposeReferenceRequest $request): JsonResponse
    {
        $principal = $this->principal($request);
        $access = ReferenceAccess::of($principal);
        if ($access->canEdit) {
            throw new ConflictHttpException('You can change Reference Data directly');
        }
        if (! $access->canPropose) {
            throw new AccessDeniedHttpException('Only an Analyst can propose Reference Data');
        }

        $proposal = match ($request->enum('action', ProposalAction::class)) {
            ProposalAction::Create => $this->review->proposeCreate(NewReference::parse($request->array('create'), 'create.'), $principal),
            ProposalAction::Edit => $this->proposeEdit($request, $principal),
            null => throw new \LogicException('Validated action missing'),
        };

        return response()->json(ProposalData::fromProposal($proposal->load(['proposer', 'reviewer', 'reference', 'result'])), 201);
    }

    /**
     * Apply the proposed change to Reference Data (Lead or Admin).
     */
    #[Response(200, 'The accepted proposal', type: 'ProposalData')]
    #[Response(409, 'Already reviewed, or the change clashes with the current data', type: 'StaleProposal')]
    public function accept(Request $request, string $id): JsonResponse
    {
        $principal = $this->principal($request);
        ReferenceAccess::requireEditor($principal);

        return $this->reviewed(fn (): ReferenceProposal => $this->review->accept($id, $principal));
    }

    /**
     * Reject the proposed change with a reason (Lead or Admin).
     */
    #[Response(200, 'The rejected proposal', type: 'ProposalData')]
    #[Response(409, 'Already reviewed', type: 'StaleProposal')]
    public function reject(Request $request, string $id): JsonResponse
    {
        $principal = $this->principal($request);
        ReferenceAccess::requireEditor($principal);
        $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $reason = $request->string('reason')->toString();

        return $this->reviewed(fn (): ReferenceProposal => $this->review->reject($id, $reason, $principal));
    }

    /** @param \Closure(): ReferenceProposal $review */
    private function reviewed(\Closure $review): JsonResponse
    {
        try {
            $proposal = $review();
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof ReferenceProposal);

            return response()->json(new StaleProposal($stale->getMessage(), ProposalData::fromProposal($current->load(['proposer', 'reviewer', 'reference', 'result']))), 409);
        }

        return response()->json(ProposalData::fromProposal($proposal->load(['proposer', 'reviewer', 'reference', 'result'])));
    }

    private function proposeEdit(ProposeReferenceRequest $request, Principal $principal): ReferenceProposal
    {
        $patch = ReferencePatch::parse($request->array('edit'));
        if ($patch->isEmpty()) {
            throw ValidationException::withMessages(['edit' => ['Nothing to change']]);
        }

        return $this->review->proposeEdit($this->items->find($request->string('reference')->toString()), $patch, $principal);
    }
}
