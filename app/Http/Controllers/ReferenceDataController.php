<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ReferenceCountsData;
use App\Data\ReferenceDetailData;
use App\Data\ReferenceItemData;
use App\Data\ReferenceListData;
use App\Data\ReferenceSyncData;
use App\Data\StaleReference;
use App\Http\Access\RequiresReferenceEditor;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Requests\RelateReferenceRequest;
use App\Http\Requests\StoreReferenceRequest;
use App\Http\Requests\UpdateReferenceRequest;
use App\Nvd\NvdVulnerabilities;
use App\ReferenceData\ImportStatus;
use App\ReferenceData\NewReference;
use App\ReferenceData\ReferenceAccess;
use App\ReferenceData\ReferenceImport;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\ReferenceItems;
use App\ReferenceData\ReferencePatch;
use App\ReferenceData\ReferencePresenter;
use App\ReferenceData\RefKind;
use App\ReferenceData\RelationType;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ReferenceDataController extends Controller
{
    public function __construct(private readonly ReferenceItems $items, private readonly ReferencePresenter $presenter, private readonly NvdVulnerabilities $nvd) {}

    /**
     * Shared Reference Data of one kind, with the size of every kind for the tabs.
     */
    #[Response(200, 'One page of items', type: 'ReferenceListData')]
    public function index(ReferenceListRequest $request): ReferenceListData
    {
        $principal = $this->principal($request);
        $kind = $request->enum('kind', RefKind::class) ?? RefKind::IntrusionSet;
        $search = trim($request->string('q')->toString());

        if ($kind === RefKind::Vulnerability && NvdVulnerabilities::isCve($search)) {
            // Typing a whole CVE id imports it; one NVD does not know simply finds nothing.
            try {
                $this->nvd->ensure([$search], $principal, 'q');
            } catch (ValidationException) {
                // Deliberately silent: the search below answers with whatever is already stored.
            }
        }
        $matches = ReferenceItem::query()->where('kind', $kind)->when($kind === RefKind::Vulnerability, static function ($q) use ($request): void {
            if ($request->has('cvss_min')) {
                $q->whereRaw("(details->>'cvss_score')::numeric >= ?", [$request->float('cvss_min')]);
            }
            if ($request->has('cvss_max')) {
                $q->whereRaw("(details->>'cvss_score')::numeric <= ?", [$request->float('cvss_max')]);
            }
            if ($request->has('kev')) {
                $in = $request->boolean('kev');
                $q->whereRaw(($in ? '' : 'not ').'coalesce(details->\'external_references\' @> ?::jsonb, false)', ['[{"source":"cisa-kev"}]']);
            }
            if ($request->filled('vuln_status')) {
                $q->whereRaw("lower(details->>'vuln_status') = ?", [mb_strtolower($request->string('vuln_status')->toString())]);
            }
        })->when($search !== '', static function ($q) use ($search): void {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
            $q->where(static fn ($w) => $w->whereRaw('lower(code) like ?', [$like])
                ->orWhereRaw('lower(name) like ?', [$like])
                ->orWhereRaw("lower(coalesce(external_id, '')) like ?", [$like])
                ->orWhereRaw("lower(coalesce(details->>'aliases', '')) like ?", [$like]));
        });
        $page = (clone $matches)->orderBy('natural_key')->orderBy('code')
            ->limit($request->integer('limit', 100))->offset($request->integer('offset'))->get();
        $sync = ReferenceImport::query()->where('status', ImportStatus::Succeeded)->latest('finished_at')->first();
        $access = ReferenceAccess::of($principal);

        return new ReferenceListData(
            $access->canEdit,
            $access->canPropose,
            $this->presenter->items($page),
            $matches->count(),
            new ReferenceCountsData(
                ReferenceItem::query()->where('kind', RefKind::ThreatActor)->count(),
                ReferenceItem::query()->where('kind', RefKind::IntrusionSet)->count(),
                ReferenceItem::query()->where('kind', RefKind::AttackPattern)->count(),
                ReferenceItem::query()->where('kind', RefKind::Vulnerability)->count(),
                ReferenceItem::query()->where('kind', RefKind::Malware)->count(),
                ReferenceItem::query()->where('kind', RefKind::Tool)->count(),
            ),
            $sync === null ? null : new ReferenceSyncData($sync->source, (string) $sync->finished_at?->toIso8601String(), $sync->counts ?? []),
        );
    }

    #[Response(200, 'The item with what it relates to and its history', type: 'ReferenceDetailData')]
    public function show(Request $request, string $ref): ReferenceDetailData
    {
        $this->principal($request);

        return $this->presenter->detail($this->items->find($ref));
    }

    /**
     * Add an item (Lead or Admin). Analysts propose instead.
     */
    #[Response(201, 'The new item', type: 'ReferenceItemData')]
    #[RequiresReferenceEditor]
    public function store(StoreReferenceRequest $request): JsonResponse
    {
        $principal = $this->principal($request);
        $item = $this->items->create(NewReference::parse($request->validated()), $principal);

        return response()->json($this->presenter->item($item), 201);
    }

    /**
     * Change an item's name, description or attributes (Lead or Admin). Attributes given replace the stored keys; send the `version` you read.
     */
    #[Response(200, 'The updated item', type: 'ReferenceItemData')]
    #[Response(409, 'Stale version; the body carries the current item', type: StaleReference::class)]
    #[RequiresReferenceEditor]
    public function update(UpdateReferenceRequest $request, string $ref): ReferenceItemData
    {
        $principal = $this->principal($request);
        $item = $this->items->find($ref);

        $changed = $this->items->change($item, $request->integer('version'), ReferencePatch::parse($request->validated()), $principal);

        return $this->presenter->item($changed);
    }

    /**
     * State that an Intrusion Set or Threat Actor `uses` an Attack Pattern, or a Threat Actor is `attributed-to` an Intrusion Set (Lead or Admin). Repeating a relation changes nothing.
     */
    #[Response(201, 'The source item with its relations', type: 'ReferenceDetailData')]
    #[RequiresReferenceEditor]
    public function relate(RelateReferenceRequest $request, string $ref): JsonResponse
    {
        $source = $this->items->find($ref);
        $target = $this->items->find($request->string('target')->toString());
        $type = $request->enum('type', RelationType::class);
        assert($type instanceof RelationType);

        $this->items->relate($source, $type, $target, $this->principal($request));

        return response()->json($this->presenter->detail($source), 201);
    }
}
