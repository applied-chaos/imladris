<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Assertions\Assertion;
use App\Data\HomeIncidentData;
use App\Data\IncidentNavigationData;
use App\Data\SectionCountsData;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceVisibility;
use App\Investigations\Investigation;
use App\Investigations\InvestigationStatus;
use App\Models\Principal;
use App\Reports\PublishedReport;
use App\Reviews\ReviewState;
use App\Reviews\ReviewStates;

/**
 * Builds the Incident side navigation for one viewer: each count goes through the seam its section's page lists with,
 * and is null when the viewer lacks the Capability that page needs. Built per request.
 */
final readonly class IncidentNavigation
{
    public static function for(Principal $viewer, Incident $incident): IncidentNavigationData
    {
        $standing = Standing::of($viewer);
        $can = static fn (Capability $capability): bool => $standing->can($capability, $incident);

        return new IncidentNavigationData($incident->reference, $incident->title, $standing->capabilities($incident), new SectionCountsData(
            $can(Capability::EvidenceReadDerived)
                ? EvidenceVisibility::within($standing, $incident)->scope(EvidenceItem::query())->where('incident_id', $incident->id)->count()
                : null,
            $can(Capability::AssertionRead) ? Assertion::query()->where('incident_id', $incident->id)->count() : null,
            $can(Capability::AssertionRead)
                ? self::needingReview(new ReviewStates, $incident)
                : null,
            $can(Capability::InvestigationRead) ? Investigation::query()->where('incident_id', $incident->id)->count() : null,
            $can(Capability::ReportRead) ? PublishedReport::query()->where('incident_id', $incident->id)->count() : null,
        ));
    }

    /**
     * Home's rows: the viewer's Roles on each Incident, Assertions needing review (the review queue's set) and open Investigations.
     *
     * @param  list<Incident>  $incidents
     * @return list<HomeIncidentData>
     */
    public static function home(Principal $viewer, array $incidents): array
    {
        $standing = Standing::of($viewer);
        $reviewStates = new ReviewStates;
        $investigating = array_values(array_filter($incidents, static fn (Incident $incident): bool => $standing->can(Capability::InvestigationRead, $incident)));
        $open = self::openInvestigations(array_map(static fn (Incident $incident): string => $incident->id, $investigating));

        return array_map(static fn (Incident $incident): HomeIncidentData => new HomeIncidentData(
            $incident->reference,
            $incident->title,
            $standing->roles($incident),
            $standing->can(Capability::AssertionRead, $incident) ? self::needingReview($reviewStates, $incident) : null,
            $standing->can(Capability::InvestigationRead, $incident) ? $open[$incident->id] ?? 0 : null,
        ), $incidents);
    }

    private static function needingReview(ReviewStates $reviewStates, Incident $incident): int
    {
        return count(array_filter($reviewStates->forIncident($incident), static fn (ReviewState $state): bool => $state->needsReview()));
    }

    /**
     * @param  list<string>  $incidentIds
     * @return array<string, int>
     */
    private static function openInvestigations(array $incidentIds): array
    {
        if ($incidentIds === []) {
            return [];
        }

        /** @var list<object{incident_id: string, open: int}> $rows */
        $rows = Investigation::query()
            ->join('investigation_revisions as current_revision', 'current_revision.id', '=', 'investigations.current_revision_id')
            ->whereIn('investigations.incident_id', $incidentIds)
            ->whereRaw("current_revision.payload->>'status' = ?", [InvestigationStatus::Open->value])
            ->groupBy('investigations.incident_id')
            ->selectRaw('investigations.incident_id, count(*) as open')
            ->toBase()->get()->all();

        return array_column($rows, 'open', 'incident_id');
    }
}
