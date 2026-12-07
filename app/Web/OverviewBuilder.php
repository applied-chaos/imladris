<?php

declare(strict_types=1);

namespace App\Web;

use App\Agents\AgentToken;
use App\Agents\AgentTokenStatus;
use App\Data\ActivityData;
use App\Data\AgentTokenData;
use App\Data\AttentionItemData;
use App\Data\AttentionKind;
use App\Data\EventData;
use App\Data\FindingData;
use App\Data\MemberData;
use App\Data\OverviewData;
use App\Data\OverviewEventData;
use App\Data\OverviewStatsData;
use App\Data\OverviewStoryData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Evidence\EvidenceStatus;
use App\Evidence\NamedMember;
use App\Findings\FindingPresenter;
use App\Findings\Support\SupportState;
use App\Findings\SupportFilter;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\Principal;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Records\AuditAction;
use App\Records\AuditEntry;
use App\Records\ReviewState;
use App\Timeline\ClockSkew;
use App\Timeline\EventKind;
use App\Timeline\Timeline;
use App\Timeline\TimelineFilter;
use Illuminate\Support\Facades\Date;

/** The Overview page's data, from the same services the API uses. */
final class OverviewBuilder
{
    private const int FEED = 8;

    private const int KEY_FINDINGS = 3;

    /** Audit entities with no record code that still read as an event in the feed (the rest, such as Citations, are noise there). */
    private const array UNCODED_ENTRIES = ['incidents', 'incident_members', 'agent_tokens'];

    public function __construct(private readonly FindingPresenter $findings, private readonly IncidentContext $context, private readonly Timeline $timeline) {}

    public function build(IncidentAccess $access, Principal $viewer): OverviewData
    {
        $incident = $access->incident;
        $id = $incident->id;
        $counts = $this->context->counts($incident);
        $findings = $this->findings->list($incident, $viewer, SupportFilter::All);

        $observations = static fn (Kind $kind): int => Observation::query()->live()->where('incident_id', $id)->where('kind', $kind)->count();
        $evidenceIds = array_values(Evidence::query()->where('incident_id', $id)->get()->map(static fn (Evidence $e): string => $e->id)->all());
        $stats = new OverviewStatsData(
            $counts->observations,
            $observations(Kind::Host),
            $observations(Kind::IpAddress),
            $counts->evidence,
            Evidence::query()->where('incident_id', $id)->where('status', EvidenceStatus::Pending)->count(),
            count(EvidenceAccess::named($evidenceIds)),
            $findings->counts->all,
            $findings->counts->supported,
            $findings->counts->unsupported,
            $findings->counts->refuted,
            $counts->events,
            ClockSkew::query()->where('incident_id', $id)->count(),
            $counts->review,
        );

        $members = IncidentMember::query()->where('incident_id', $id)->with(['principal', 'adder'])->orderBy('created_at')->orderBy('id')->get();
        $lead = $members->first(static fn (IncidentMember $m): bool => $m->role === Role::Lead)?->principal->username;
        $tokens = $access->role->atLeast(Role::Analyst) ? $this->activeTokens($id) : [];

        return new OverviewData(
            $lead,
            $stats,
            $this->attention($findings->items, $id, $tokens),
            $this->activity($id, $access->role === Role::Lead),
            array_values($members->map(static fn (IncidentMember $m): MemberData => MemberData::fromMember($m))->all()),
            array_map(static fn (AgentToken $t): AgentTokenData => AgentTokenData::fromToken($t), $tokens),
            $this->keyFindings($findings->items),
            $this->story($incident),
        );
    }

    /** @return list<AgentToken> */
    private function activeTokens(string $incidentId): array
    {
        return array_values(AgentToken::query()->where('incident_id', $incidentId)->with(['agent', 'issuer'])->orderBy('expires_at')->get()
            ->filter(static fn (AgentToken $t): bool => $t->status() === AgentTokenStatus::Active)->all());
    }

    /**
     * @param  list<FindingData>  $findings
     * @param  list<AgentToken>  $tokens
     * @return list<AttentionItemData>
     */
    private function attention(array $findings, string $incidentId, array $tokens): array
    {
        $items = [];
        foreach ($findings as $finding) {
            if ($finding->state === SupportState::Refuted) {
                $items[] = new AttentionItemData(AttentionKind::FindingRefuted, $finding->code, "{$finding->code} is Refuted", $finding->why ?? 'A Citation refutes it. Answer it before the Report is approved.');
            } elseif (! $finding->supported) {
                $items[] = new AttentionItemData(AttentionKind::FindingUnsupported, $finding->code, "{$finding->code} is Unsupported", $finding->why ?? 'No Citations yet.');
            }
        }
        foreach (Evidence::query()->where('incident_id', $incidentId)->where('status', EvidenceStatus::Pending)->orderBy('code')->get() as $evidence) {
            $items[] = new AttentionItemData(AttentionKind::EvidencePending, $evidence->code, "{$evidence->code} upload is pending", 'The upload has not been completed. It cannot be cited yet.');
        }
        $soon = Date::now()->addDays(7);
        foreach ($tokens as $token) {
            if ($token->expires_at->lessThanOrEqualTo($soon)) {
                $items[] = new AttentionItemData(AttentionKind::TokenExpiring, $token->agent->username, "Agent token for {$token->agent->username} expires {$token->expires_at->toDateString()}", 'Mint a new token before then, or the Agent loses access.');
            }
        }

        return $items;
    }

    /**
     * @param  list<FindingData>  $findings
     * @return list<FindingData>
     */
    private function keyFindings(array $findings): array
    {
        $key = array_values(array_filter($findings, static fn (FindingData $f): bool => $f->supported && $f->review_state === ReviewState::Accepted));
        usort($key, static fn (FindingData $a, FindingData $b): int => [$b->confidence ?? -1, $a->code] <=> [$a->confidence ?? -1, $b->code]);

        return array_slice($key, 0, self::KEY_FINDINGS);
    }

    private function story(Incident $incident): OverviewStoryData
    {
        $filter = new TimelineFilter(reviewStates: [ReviewState::Accepted], kinds: array_filter(EventKind::cases(), static fn (EventKind $k): bool => $k !== EventKind::IncidentStatus));
        $first = $this->timeline->matching($incident, $filter, limit: 1);
        $matched = $first['matched'];
        $last = $matched > 1 ? $this->timeline->matching($incident, $filter, limit: 1, offset: $matched - 1)['events'] : $first['events'];
        $brief = static fn (?EventData $e): ?OverviewEventData => $e === null ? null : new OverviewEventData($e->code, $e->title, $e->time);

        return new OverviewStoryData($brief($first['events'][0] ?? null), $brief($last[0] ?? null), $matched);
    }

    /** @return list<ActivityData> consecutive entries by one author with one action on one entity type grouped */
    private function activity(string $incidentId, bool $lead): array
    {
        $entries = AuditEntry::query()->with('author')->where('incident_id', $incidentId)->orderByDesc('sequence')->limit(self::FEED * 50)->get();
        $out = [];
        $records = [];
        foreach ($entries as $entry) {
            if ($entry->entity_type === (new NamedMember)->getTable() && ! $lead) {
                continue;
            }
            $snapshot = $entry->after ?? $entry->before;
            $code = $entry->entity_type === 'citations' ? null : ($snapshot['code'] ?? null);
            if (! is_string($code) && ! in_array($entry->entity_type, self::UNCODED_ENTRIES, true)) {
                continue;
            }
            $last = array_key_last($out);
            if ($last !== null && $out[$last]->author === $entry->author->username && $out[$last]->entity_type === $entry->entity_type && $out[$last]->action->value === $entry->action) {
                $out[$last]->count++;
                $records[$last][is_string($code) ? $code : $entry->entity_id] = true;
                $out[$last]->records = count($records[$last]);

                continue;
            }
            if (count($out) === self::FEED) {
                break;
            }
            $records[] = [is_string($code) ? $code : $entry->entity_id => true];
            $out[] = new ActivityData($entry->sequence, $entry->occurred_at->toIso8601String(), $entry->author->username, $entry->author->kind, $entry->entity_type, AuditAction::from($entry->action), is_string($code) ? $code : null, is_array($snapshot) && is_string($snapshot['review_state'] ?? null) ? ReviewState::tryFrom($snapshot['review_state']) : null);
        }

        return $out;
    }
}
