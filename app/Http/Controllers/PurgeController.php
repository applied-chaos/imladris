<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\PurgeData;
use App\Data\PurgePage;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Http\Access\RequiresAdmin;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\Requests\PurgeRequest;
use App\Incidents\Incident;
use App\Purges\Purge;
use App\Purges\Purges;
use App\Purges\PurgeSubject;
use App\Purges\PurgeTarget;
use App\Purges\RunPurge;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Administrator Purge of an Incident, Evidence Item or Observation (ADR 0048). People only: Agents are refused. */
final class PurgeController extends Controller
{
    public function __construct(private readonly Purges $purges) {}

    /** Every Purge, newest first, finished or not (Administrator only). */
    #[Response(200, 'A page of Purges', type: 'PurgePage')]
    #[Response(403, 'Requires an Administrator')]
    #[RequiresAdmin]
    public function index(Request $request): PurgePage
    {
        $page = CursorPage::of(
            Purge::query()->with('requester')->orderByDesc('requested_at')->orderByDesc('id'),
            $request,
            static fn (Purge $purge): PurgeData => PurgeData::fromPurge($purge),
        );

        return new PurgePage($page['data'], $page['next_cursor']);
    }

    #[Response(200, 'The Purge', type: 'PurgeData')]
    #[Response(403, 'Requires an Administrator')]
    #[Response(404, 'No such Purge')]
    #[RequiresAdmin]
    public function show(Request $request, string $purge): PurgeData
    {
        return PurgeData::fromPurge(Purge::query()->find($purge) ?? throw new NotFoundHttpException);
    }

    /**
     * Purge an Incident, Evidence Item or Observation: `{subject, reason, confirm}`, where `subject` is its reference (`INC-3`,
     * `EVD-90`, `OBS-900`) and `confirm` types it again. Removes the content (Evidence bytes in every S3 version unless another
     * Evidence Item shares them; Observation content; for an Incident everything it owns) and leaves tombstones; Assertions that
     * rested on it show "support purged". The work runs in the background: 202 while it is unfinished, 200 once complete. Asking
     * again for a record whose Purge stopped part way resumes it; a different reason is 409. Earlier audit content about the
     * record is cleared and the Purge is audited.
     */
    #[Response(202, 'Purge accepted and running', type: 'PurgeData')]
    #[Response(200, 'Already purged', type: 'PurgeData')]
    #[Response(403, 'Requires an Administrator')]
    #[Response(404, 'No such Incident, Evidence Item or Observation')]
    #[Response(409, 'Purged before with another reason, or an Evidence Item is still being verified')]
    #[Response(422, 'No reason, a confirmation that does not match, an unsupported reference, or an Incident with sub-incidents that are not purged')]
    #[RequiresAdmin]
    public function store(PurgeRequest $request): JsonResponse
    {
        $subject = $request->subject();
        if (! $request->confirmed()) {
            throw new ApiException(422, 'validation.failed', "Type {$subject} to confirm.", ['confirm' => ["Type {$subject} to confirm."]]);
        }
        $target = PurgeTarget::find($subject) ?? throw new NotFoundHttpException;
        $this->refuseWhatCannotRunYet($target);

        [$created, $purge] = $this->purges->request($this->principal($request), $target, $request->reason());
        if (! $created && $purge->subject_type === $target->subject && $purge->reason !== $request->reason()) {
            throw new ApiException(409, 'purge.already_requested', "{$subject} already has a Purge with another reason.");
        }
        if ($purge->completed_at === null) {
            RunPurge::dispatch($purge->id);
        }

        return response()->json(PurgeData::fromPurge($purge), $purge->completed_at === null ? 202 : 200);
    }

    private function refuseWhatCannotRunYet(PurgeTarget $target): void
    {
        if ($target->subject === PurgeSubject::Incident
            && Incident::query()->where('parent_id', $target->id)->whereNull('purged_at')->exists()) {
            throw new ApiException(422, 'purge.sub_incidents', "{$target->reference} has sub-incidents that are not purged; purge them first.", ['subject' => ['Purge its sub-incidents first.']]);
        }
        if ($target->subject === PurgeSubject::EvidenceItem
            && EvidenceItem::query()->whereKey($target->id)->where('state', EvidenceState::Verifying->value)->exists()) {
            throw new ApiException(409, 'purge.verifying', "{$target->reference} is still being verified; try again when it has finished.");
        }
    }
}
