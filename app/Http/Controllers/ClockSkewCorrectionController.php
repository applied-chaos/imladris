<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ClockSkewCorrectionData;
use App\Data\ClockSkewCorrectionPage;
use App\Data\StaleClockSkewCorrection;
use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceVisibility;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\Requests\RecordClockSkewRequest;
use App\Http\Requests\ReviseClockSkewRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\Capability;
use App\Observations\ClockSkew\ClockSkewCorrection;
use App\Observations\ClockSkew\ClockSkewCorrections;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

/**
 * Clock-skew Corrections recorded in an Incident (ADR 0046). They change what views show, never what is stored.
 */
final class ClockSkewCorrectionController extends Controller
{
    public function __construct(private readonly ClockSkewCorrections $corrections) {}

    /**
     * The Incident's live Clock-skew Corrections, oldest first.
     */
    #[Response(200, 'A page of corrections', type: 'ClockSkewCorrectionPage')]
    #[Response(403, 'Needs observation.read on the Incident')]
    #[RequiresCapability(Capability::ObservationRead)]
    public function index(Request $request, string $incident): ClockSkewCorrectionPage
    {
        $page = CursorPage::of(
            ClockSkewCorrection::query()->where('incident_id', $this->incident($request)->id)->with(ClockSkewCorrection::RELATIONS)->orderBy('id'),
            $request,
            static fn (ClockSkewCorrection $c): ClockSkewCorrectionData => ClockSkewCorrectionData::fromCorrection($c),
        );

        return new ClockSkewCorrectionPage($page['data'], $page['next_cursor']);
    }

    /**
     * Record that a source's clock was off: `{source, offset_seconds, valid_from, valid_until, rationale}`. `source` is an
     * Evidence Item (`EVD-1`) of this Incident, whose correction applies to Observations citing it, or an Entity (`ENT-1`),
     * whose correction applies to Observations linking it with the role `source`. `offset_seconds` is added to a stored time to
     * get the real one: a clock four minutes fast is -240. It applies to times in `[valid_from, valid_until)`. Windows on one
     * source must not overlap.
     */
    #[Response(201, 'Recorded', type: 'ClockSkewCorrectionData')]
    #[Response(403, 'Needs clock_skew.manage on the Incident')]
    #[Response(422, 'Invalid, an unknown source or an overlapping window')]
    #[RequiresCapability(Capability::ClockSkewManage)]
    public function store(RecordClockSkewRequest $request, string $incident): JsonResponse
    {
        $on = $this->incident($request);
        $reference = $request->string('source')->toString();
        $source = EvidenceVisibility::of($this->principal($request), $on)->scope(EvidenceItem::query())->where('incident_id', $on->id)->whereIdOrReference($reference)->first()
            ?? Entity::findByIdOrReference($reference)
            ?? throw new ApiException(422, 'validation.failed', 'No such Evidence Item of this Incident or Entity.', ['source' => ['No such Evidence Item of this Incident or Entity.']]);

        $correction = $this->corrections->record($on, $source, $request->integer('offset_seconds'), $request->from(), $request->until(), $request->rationale(), $this->principal($request));

        return response()->json(ClockSkewCorrectionData::fromCorrection($correction->load(ClockSkewCorrection::RELATIONS)), 201);
    }

    /**
     * Change a correction's offset, window or rationale (not its source); send the `version` you read. Every revision is
     * audited, and views change at once.
     */
    #[Response(200, 'Revised', type: 'ClockSkewCorrectionData')]
    #[Response(403, 'Needs clock_skew.manage on the Incident')]
    #[Response(409, 'Stale version; the body carries the current correction', type: StaleClockSkewCorrection::class)]
    #[Response(422, 'Invalid, or the window overlaps another on the source')]
    #[RequiresCapability(Capability::ClockSkewManage)]
    public function update(ReviseClockSkewRequest $request, string $incident, string $correction): JsonResponse
    {
        $held = $this->find($request, $correction);
        $changes = [];
        $request->has('offset_seconds') && $changes['offset_seconds'] = $request->integer('offset_seconds');
        $request->has('rationale') && $changes['rationale'] = trim($request->string('rationale')->toString());
        $request->has('valid_from') && $changes['valid_from'] = new CarbonImmutable($request->string('valid_from')->toString());
        $request->has('valid_until') && $changes['valid_until'] = new CarbonImmutable($request->string('valid_until')->toString());
        if (($changes['rationale'] ?? 'x') === '') {
            throw new ApiException(422, 'validation.failed', 'Give a rationale.', ['rationale' => ['Give a rationale.']]);
        }
        $from = $changes['valid_from'] ?? $held->valid_from;
        $until = $changes['valid_until'] ?? $held->valid_until;
        if ($from >= $until) {
            throw new ApiException(422, 'validation.failed', 'valid_until must be after valid_from.', ['valid_until' => ['valid_until must be after valid_from.']]);
        }

        $revised = $this->corrections->revise($held, $request->integer('version'), $changes, $this->principal($request));

        return response()->json(ClockSkewCorrectionData::fromCorrection($revised->load(ClockSkewCorrection::RELATIONS)));
    }

    /**
     * Withdraw a correction (send `?version=`). Views stop applying it; it stays in the audit log.
     */
    #[Response(204, 'Revoked')]
    #[Response(403, 'Needs clock_skew.manage on the Incident')]
    #[Response(409, 'Stale version; the body carries the current correction', type: StaleClockSkewCorrection::class)]
    #[RequiresCapability(Capability::ClockSkewManage)]
    public function destroy(VersionRequest $request, string $incident, string $correction): HttpResponse
    {
        $this->find($request, $correction)->tombstone($request->integer('version'), $this->principal($request));

        return response()->noContent();
    }

    private function find(Request $request, string $correction): ClockSkewCorrection
    {
        return ClockSkewCorrection::query()->where('incident_id', $this->incident($request)->id)->whereKey($correction)->firstOr(static fn () => abort(404));
    }
}
