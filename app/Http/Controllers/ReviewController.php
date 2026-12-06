<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ReviewDetailData;
use App\Data\ReviewQueueData;
use App\Filters\FilterException;
use App\Http\Access\RequiresRole;
use App\Http\Requests\BulkAcceptRequest;
use App\Http\Requests\ReviewQueueRequest;
use App\Http\Requests\ReviewReasonRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Review\ReviewKind;
use App\Review\ReviewPresenter;
use App\Review\Reviews;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ReviewController extends Controller
{
    public function __construct(private readonly Reviews $reviews, private readonly ReviewPresenter $presenter) {}

    /**
     * Claims awaiting review (Review State `proposed`), newest first, optionally of one `kind`, by one `agent` or created by one `import` (IM-001). `filter` takes the shared `field:value` grammar (kind, agent, author, import, state, tag, category, highlighted; `-` negates; bare words match code and text). Counts ignore the filters.
     */
    #[Response(200, 'The queue with counts per kind and Agent', type: 'ReviewQueueData')]
    #[RequiresRole(Role::Viewer)]
    public function index(ReviewQueueRequest $request, string $code): ReviewQueueData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $agent = $request->query('agent');
        $import = $request->query('import');

        try {
            return $this->presenter->queue($access->incident, $principal, $request->enum('kind', ReviewKind::class), is_string($agent) ? $agent : null, is_string($import) ? $import : null, $request->string('filter')->toString());
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
    }

    /**
     * A claim with its Citations, support chain, last decision and the Findings that rely on it.
     */
    #[Response(200, 'The claim under review', type: 'ReviewDetailData')]
    public function show(Request $request, string $code, string $claim): ReviewDetailData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->presenter->detail($access->incident, $principal, $this->reviews->find($access->incident, $claim));
    }

    /**
     * Accept a claim, or reverse a rejection. People only (Agents get 403). Refused with 409 unless Supported; accepting what is already accepted changes nothing.
     */
    #[Response(200, 'The claim after the decision', type: 'ReviewDetailData')]
    #[Response(409, 'The claim is not Supported')]
    #[RequiresRole(Role::Analyst, human: true)]
    public function accept(ReviewReasonRequest $request, string $code, string $claim): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $done = $this->reviews->accept($access->incident, $principal, [$claim], $request->reason());

        return response()->json($this->presenter->detail($access->incident, $principal, $done[0]));
    }

    /**
     * Reject a claim with a `reason`; Findings relying on it become Unsupported. People only (Agents get 403). Rejecting what is already rejected changes nothing.
     */
    #[Response(200, 'The claim after the decision', type: 'ReviewDetailData')]
    #[Response(422, 'A reason is required')]
    #[RequiresRole(Role::Analyst, human: true)]
    public function reject(ReviewReasonRequest $request, string $code, string $claim): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        if ($request->reason() === '') {
            throw ValidationException::withMessages(['reason' => ['A reason is required to reject a claim.']]);
        }
        $done = $this->reviews->reject($access->incident, $principal, $claim, $request->reason());

        return response()->json($this->presenter->detail($access->incident, $principal, $done[0]));
    }

    /**
     * Accept up to 200 claims at once. If any is not Supported (409) or unknown (404) none is accepted.
     */
    #[Response(200, 'The accepted claims', type: 'list<ReviewClaimData>')]
    #[Response(409, 'A claim is not Supported; nothing was accepted')]
    #[RequiresRole(Role::Analyst, human: true)]
    public function acceptMany(BulkAcceptRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $done = $this->reviews->accept($access->incident, $principal, $request->codes(), '');

        return response()->json($this->presenter->summaries($access->incident, $principal, $done));
    }
}
