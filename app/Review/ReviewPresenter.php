<?php

declare(strict_types=1);

namespace App\Review;

use App\Agents\AgentToken;
use App\Citations\Citation;
use App\Data\ReliantFindingData;
use App\Data\ReviewAgentCountData;
use App\Data\ReviewCitationData;
use App\Data\ReviewClaimData;
use App\Data\ReviewCountsData;
use App\Data\ReviewDetailData;
use App\Data\ReviewImportCountData;
use App\Data\ReviewQueueData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraph;
use App\Findings\Support\SupportGraphLoader;
use App\Imports\ImportLedger;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Observation;
use App\Records\Confidence;
use App\Records\ReviewState;

/** The review queue as the API shows it. Restricted Evidence the reader is not named on shows its code only. */
final class ReviewPresenter
{
    public function __construct(private readonly Reviews $reviews, private readonly SupportGraphLoader $loader, private readonly Supporter $supporter, private readonly ImportLedger $imports) {}

    public function queue(Incident $incident, Principal $viewer, ?ReviewKind $kind, ?string $agent, ?string $import = null): ReviewQueueData
    {
        $imports = $this->imports->codesByRecord($incident);
        $proposed = array_values(array_filter($this->reviews->claims($incident), static fn (Claim $c): bool => $c->state === ReviewState::Proposed));
        $graph = $this->graph($incident, $viewer);
        $shown = array_values(array_filter($proposed, static fn (Claim $c): bool => ($kind === null || $c->kind === $kind) && ($agent === null || $c->author->username === $agent) && ($import === null || ($imports[$c->record->id] ?? null) === $import)));
        usort($shown, static fn (Claim $a, Claim $b): int => [$b->proposedAt()->getTimestamp(), $b->code] <=> [$a->proposedAt()->getTimestamp(), $a->code]);

        $perKind = static fn (ReviewKind $k): int => count(array_filter($proposed, static fn (Claim $c): bool => $c->kind === $k));
        $perAgent = [];
        foreach ($proposed as $claim) {
            $perAgent[$claim->author->username] = ($perAgent[$claim->author->username] ?? 0) + 1;
        }
        ksort($perAgent);
        $perImport = [];
        foreach ($proposed as $claim) {
            if (isset($imports[$claim->record->id])) {
                $perImport[$imports[$claim->record->id]] = ($perImport[$imports[$claim->record->id]] ?? 0) + 1;
            }
        }
        ksort($perImport);

        return new ReviewQueueData(
            array_map(fn (Claim $c): ReviewClaimData => $this->summary($c, $graph, $imports), $shown),
            new ReviewCountsData(count($proposed), $perKind(ReviewKind::Finding), $perKind(ReviewKind::Relationship), $perKind(ReviewKind::Verdict), $perKind(ReviewKind::ReferenceLink), $perKind(ReviewKind::Observation), $perKind(ReviewKind::Event), $perKind(ReviewKind::ClockSkew), $perKind(ReviewKind::CourseOfAction), $perKind(ReviewKind::Indicator)),
            array_map(static fn (string $name, int $count): ReviewAgentCountData => new ReviewAgentCountData($name, $count), array_keys($perAgent), array_values($perAgent)),
            array_map(static fn (string $code, int $count): ReviewImportCountData => new ReviewImportCountData($code, $count), array_keys($perImport), array_values($perImport)),
        );
    }

    /**
     * @param  list<Claim>  $claims
     * @return list<ReviewClaimData>
     */
    public function summaries(Incident $incident, Principal $viewer, array $claims): array
    {
        $graph = $this->graph($incident, $viewer);
        $imports = $this->imports->codesByRecord($incident);

        return array_map(fn (Claim $c): ReviewClaimData => $this->summary($c, $graph, $imports), $claims);
    }

    public function detail(Incident $incident, Principal $viewer, Claim $claim): ReviewDetailData
    {
        $graph = $this->graph($incident, $viewer);
        $latest = ClaimReview::query()->with('author')->where('claim_type', $claim->kind)->where('claim_id', $claim->record->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        $issuer = $claim->author->kind === PrincipalKind::Agent
            ? AgentToken::query()->with('issuer')->where('principal_id', $claim->author->id)->where('incident_id', $incident->id)->orderByDesc('created_at')->first()?->issuer->username
            : null;
        $reliant = [];
        foreach ($graph->reliantFindings($claim->node()) as $id) {
            $key = (new Node(NodeKind::Finding, $id))->key();
            $reliant[] = new ReliantFindingData($graph->codes[$key], $graph->labels[$key] ?? '');
        }
        usort($reliant, static fn (ReliantFindingData $a, ReliantFindingData $b): int => strcmp($a->code, $b->code));

        return ReviewDetailData::fromSummary(
            $this->summary($claim, $graph, $this->imports->codesByRecord($incident)),
            $issuer,
            $latest?->author->username,
            $latest?->created_at?->toIso8601String(),
            $latest->reason ?? '',
            $this->citations($claim, $graph, $viewer),
            $claim->kind->needsSupport($claim->record) ? $this->supporter->evaluate($graph, $claim->node()) : null,
            $reliant,
        );
    }

    private function graph(Incident $incident, Principal $viewer): SupportGraph
    {
        $ids = Evidence::query()->where('incident_id', $incident->id)->pluck('id')->all();

        return $this->loader->load($incident, EvidenceAccess::hiddenFrom($viewer, array_values(array_filter($ids, is_string(...)))));
    }

    /** @param array<string, string> $imports Import code by record id */
    private function summary(Claim $claim, SupportGraph $graph, array $imports): ReviewClaimData
    {
        $support = $claim->kind->needsSupport($claim->record) ? $this->supporter->evaluate($graph, $claim->node()) : null;
        $label = $graph->labels[$claim->node()->key()] ?? ($claim->record instanceof Observation ? $claim->record->name : $claim->code);

        return new ReviewClaimData(
            $claim->code,
            $claim->kind,
            $label,
            $claim->author->username,
            $claim->author->kind,
            $claim->state,
            $support?->state,
            $support->counted_links ?? 0,
            $claim->confidence,
            Confidence::label($claim->confidence),
            $claim->proposedAt()->toIso8601String(),
            $imports[$claim->record->id] ?? null,
        );
    }

    /** @return list<ReviewCitationData> */
    private function citations(Claim $claim, SupportGraph $graph, Principal $viewer): array
    {
        if ($claim->kind !== ReviewKind::Observation && $claim->kind !== ReviewKind::ClockSkew) {
            return array_map(static fn ($cite): ReviewCitationData => new ReviewCitationData(
                $graph->code($cite->target),
                $cite->target->kind,
                $cite->stance,
                $graph->labels[$cite->target->key()] ?? '',
                $cite->locator,
                $cite->excerpt,
            ), $graph->citationsOf($claim->node()));
        }

        $citations = Citation::query()->with('evidence')->on($claim->kind->claimType(), $claim->record->id)->get();
        $hidden = EvidenceAccess::hiddenFrom($viewer, array_values(array_unique(array_map(static fn (Citation $c): string => $c->evidence_id, $citations->all()))));

        return array_values(array_map(static function (Citation $c) use ($hidden): ReviewCitationData {
            $restricted = in_array($c->evidence_id, $hidden, true);

            return new ReviewCitationData($c->evidence->code, NodeKind::Evidence, $c->stance, $restricted ? '' : $c->evidence->title, $restricted ? '' : $c->locator, $restricted ? '' : $c->excerpt);
        }, $citations->all()));
    }
}
