<?php

declare(strict_types=1);

namespace App\Http;

use App\Actions\CourseOfAction;
use App\Actions\CourseOfActionViews;
use App\Agents\AgentToken;
use App\Auth\Allowlist\AllowlistEntry;
use App\Categories\Category;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Data\AgentTokenData;
use App\Data\CategoryData;
use App\Data\MarkingsData;
use App\Data\MemberData;
use App\Data\ProposalData;
use App\Data\ReportData;
use App\Data\SettingsData;
use App\Data\StaleAgentToken;
use App\Data\StaleAllowlistEntry;
use App\Data\StaleCategory;
use App\Data\StaleCitation;
use App\Data\StaleClockSkew;
use App\Data\StaleCourseOfAction;
use App\Data\StaleEvent;
use App\Data\StaleFinding;
use App\Data\StaleFindingCitation;
use App\Data\StaleIncident;
use App\Data\StaleIndicator;
use App\Data\StaleMarkings;
use App\Data\StaleMember;
use App\Data\StaleObservation;
use App\Data\StaleProposal;
use App\Data\StaleReference;
use App\Data\StaleReferenceLink;
use App\Data\StaleRelationship;
use App\Data\StaleReport;
use App\Data\StaleRetention;
use App\Data\StaleSavedFilter;
use App\Data\StaleSettings;
use App\Data\StaleTag;
use App\Data\StaleVerdict;
use App\Findings\Finding;
use App\Findings\FindingCitation;
use App\Findings\FindingPresenter;
use App\Http\Controllers\AllowlistController;
use App\Http\Controllers\MarkingsController;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentMember;
use App\Incidents\IncidentPresenter;
use App\Incidents\Role;
use App\Indicators\Indicator;
use App\Indicators\IndicatorViews;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\ObservationPresenter;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Observations\VerdictPresenter;
use App\Records\Markings;
use App\Records\StaleRecord;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinkPresenter;
use App\ReferenceData\ReferencePresenter;
use App\ReferenceData\ReferenceProposal;
use App\Reports\IncidentReport;
use App\Retention\RetentionPeriod;
use App\Settings\SystemSettings;
use App\Tags\Tag;
use App\Tags\TagCatalogue;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use App\Timeline\EventViews;
use App\Timeline\SavedFilter;
use App\Timeline\SavedFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * The one place a `StaleRecord` becomes its 409 response: `{message, current}` where `current` is the stored record
 * in the shape the route answers with. The record's class picks the body; the Markings route is the one route that
 * answers with something other than the record's own shape.
 */
final class StaleResponse
{
    public function __construct(
        private readonly IncidentPresenter $incidents,
        private readonly ObservationPresenter $observations,
        private readonly FindingPresenter $findings,
        private readonly VerdictPresenter $verdicts,
        private readonly ReferenceLinkPresenter $links,
        private readonly ReferencePresenter $references,
        private readonly EventViews $events,
        private readonly CourseOfActionViews $actions,
        private readonly IndicatorViews $indicators,
        private readonly SavedFilters $filters,
        private readonly RetentionOverviewPresenter $retention,
        private readonly TagCatalogue $tags,
    ) {}

    public function __invoke(StaleRecord $stale, Request $request): ?JsonResponse
    {
        $body = $this->body($stale, $request);

        return $body === null ? null : response()->json($body, 409);
    }

    private function body(StaleRecord $stale, Request $request): ?Data
    {
        $current = $stale->current;
        $message = $stale->getMessage();
        $principal = $request->user();
        $code = $request->route('code');

        if ($request->route()?->getController() instanceof MarkingsController && is_string($code) && $principal instanceof Principal) {
            $incident = IncidentAccess::require($principal, $code, Role::Viewer)->incident;
            $record = $request->route('record');
            assert(is_string($record));

            return new StaleMarkings($message, new MarkingsData($record, Markings::tlp($current, $incident), Markings::pap($current, $incident), $current->version, $current->tlp === null, $current->pap === null));
        }

        return match (true) {
            $current instanceof SystemSettings => new StaleSettings($message, SettingsData::fromSettings($current)),
            $current instanceof AllowlistEntry => new StaleAllowlistEntry($message, AllowlistController::entry($current)),
            $current instanceof Category => new StaleCategory($message, CategoryData::fromCategory($current)),
            $current instanceof Tag => new StaleTag($message, $this->tags->view($current)),
            $current instanceof ReferenceItem => new StaleReference($message, $this->references->item($current)),
            $current instanceof ReferenceProposal => new StaleProposal($message, ProposalData::fromProposal($current->load(['proposer', 'reviewer', 'reference', 'result']))),
            $current instanceof AgentToken => new StaleAgentToken($message, AgentTokenData::fromToken($current->load(['agent', 'issuer']))),
            $current instanceof RetentionPeriod && is_string($code) => new StaleRetention($message, $this->retention->row($code)),
            $current instanceof SavedFilter => new StaleSavedFilter($message, $this->filters->view($current)),
            $current instanceof IncidentMember => new StaleMember($message, MemberData::fromMember($current->load(['principal', 'adder']))),
            $current instanceof IncidentReport => new StaleReport($message, ReportData::of($current->load(['author', 'approver']))),
            $current instanceof ClockSkew => new StaleClockSkew($message, $this->events->skew($current)),
            $principal instanceof Principal && is_string($code) => $this->incidentBody($stale, $principal, $code),
            default => null,
        };
    }

    private function incidentBody(StaleRecord $stale, Principal $principal, string $code): ?Data
    {
        $current = $stale->current;
        $message = $stale->getMessage();
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return match (true) {
            $current instanceof Incident => new StaleIncident($message, $this->incidents->one($current, $access->role)),
            $current instanceof Observation => new StaleObservation($message, $this->observations->observation($current)),
            $current instanceof Relationship => new StaleRelationship($message, $this->observations->relationships([$current], $principal)[0]),
            $current instanceof Verdict => new StaleVerdict($message, $this->verdicts->verdicts([$current], $principal)[0]),
            $current instanceof ReferenceLink => new StaleReferenceLink($message, $this->links->links([$current], $principal)[0]),
            $current instanceof Event => new StaleEvent($message, $this->events->summary($access->incident, $current)),
            $current instanceof CourseOfAction => new StaleCourseOfAction($message, $this->actions->summary($access->incident, $current)),
            $current instanceof Indicator => new StaleIndicator($message, $this->indicators->summary($access->incident, $current)),
            $current instanceof Finding => new StaleFinding($message, $this->findings->summary($access->incident, $current, $principal)),
            $current instanceof FindingCitation => $this->findingCitation($stale, $current->finding_id, $access->incident, $principal),
            $current instanceof Citation && $current->claim_type === ClaimType::Finding => $this->findingCitation($stale, $current->claim_id, $access->incident, $principal),
            $current instanceof Citation => new StaleCitation($message, $this->observations->citation($current, $principal)),
            default => null,
        };
    }

    private function findingCitation(StaleRecord $stale, string $findingId, Incident $incident, Principal $principal): StaleFindingCitation
    {
        $finding = Finding::query()->findOrFail($findingId);

        return new StaleFindingCitation($stale->getMessage(), $this->findings->citation($incident, $finding, $stale->current->id, $principal));
    }
}
