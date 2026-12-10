<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

use App\Assertions\AssertionPayload;
use App\Assertions\AssertionType;
use App\Data\EntityRefData;
use App\Data\EstateAssertionData;
use App\Data\VulnerabilityInstanceData;
use App\Data\VulnerabilityStateData;
use App\Data\VulnerabilitySummaryData;
use App\Entities\Entity;
use App\Entities\EntityRevision;
use App\Estate\EstateReadings;
use App\Estate\StateReadingLoader;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Vulnerability Instances a Principal may see (linked to an Incident where they hold `vulnerability.read`), read from
 * those Incidents' State Assertions by the Estate overview's rule.
 */
final class InstancePresenter
{
    private ?EstateReadings $readings = null;

    /** @var array<string, string>|null */
    private ?array $standIns = null;

    /** @param array<string, Incident> $incidents the Incidents the viewer may read Vulnerabilities in, by id */
    private function __construct(private readonly array $incidents) {}

    public static function for(Principal $viewer): self
    {
        $standing = Standing::of($viewer);
        $readable = [];
        foreach (Incident::query()->visibleTo($viewer)->get() as $incident) {
            if ($standing->can(Capability::VulnerabilityRead, $incident)) {
                $readable[$incident->id] = $incident;
            }
        }

        return new self($readable);
    }

    /** @return list<Incident> */
    public function incidents(): array
    {
        return array_values($this->incidents);
    }

    /**
     * Instances linked to a readable Incident (`$incident` narrows to one, which must be readable). Two rows for one Vulnerability on
     * one Entity (left by a merge) are one Instance, the oldest, linked wherever either was; see `InstanceGroups`.
     *
     * @return Builder<VulnerabilityInstance>
     */
    public function visible(?Incident $incident = null): Builder
    {
        $ids = $incident === null ? array_keys($this->incidents) : [$incident->id];

        return VulnerabilityInstance::query()->select('vulnerability_instances.*')
            ->whereNotExists(static fn (QueryBuilder $older) => $older->selectRaw('1')->from('vulnerability_instances as older')
                ->whereColumn('older.vulnerability_id', 'vulnerability_instances.vulnerability_id')
                ->whereRaw(InstanceGroups::OLDER_CANONICAL_ENTITY.' = '.InstanceGroups::CANONICAL_ENTITY)
                ->whereRaw('(older.created_at, older.reference_number) < (vulnerability_instances.created_at, vulnerability_instances.reference_number)'))
            ->whereExists(static fn (QueryBuilder $links) => $links->selectRaw('1')->from('vulnerability_instance_incidents')
                ->join('vulnerability_instances as member', 'member.id', '=', 'vulnerability_instance_incidents.instance_id')
                ->whereColumn('member.vulnerability_id', 'vulnerability_instances.vulnerability_id')
                ->whereRaw(InstanceGroups::MEMBER_CANONICAL_ENTITY.' = '.InstanceGroups::CANONICAL_ENTITY)
                ->whereIn('vulnerability_instance_incidents.incident_id', $ids));
    }

    /** The Instance the reference or id names as a reader sees it (a duplicate left by a merge is its oldest twin), or null. */
    public function find(string $reference, ?Incident $incident = null): ?VulnerabilityInstance
    {
        $named = VulnerabilityInstance::query()->whereIdOrReference($reference)->first();
        if ($named === null) {
            return null;
        }

        return $this->visible($incident)->where('vulnerability_instances.id', $this->standIns()[$named->id] ?? $named->id)->first();
    }

    /**
     * @param  iterable<VulnerabilityInstance>  $instances
     * @return list<VulnerabilityInstanceData>
     */
    public function present(iterable $instances): array
    {
        $instances = array_values([...$instances]);
        $ids = array_map(static fn (VulnerabilityInstance $instance): string => $instance->id, $instances);
        $vulnerabilities = Vulnerability::query()->with('current')->whereIn('id', array_unique(array_map(static fn (VulnerabilityInstance $i): string => $i->vulnerability_id, $instances)))->get()->keyBy('id');
        $entities = $this->entities($instances);
        $authors = [];
        foreach (Principal::query()->whereIn('id', array_unique(array_map(static fn (VulnerabilityInstance $i): string => $i->author_id, $instances)))->get(['id', 'username']) as $author) {
            $authors[$author->id] = $author->username;
        }

        $twins = [];
        foreach ($this->standIns() as $twin => $standsFor) {
            $twins[$standsFor][] = $twin;
        }
        $linked = [];
        $linkedTo = DB::table('vulnerability_instance_incidents')->whereIn('instance_id', [...$ids, ...array_merge([], ...array_map(static fn (string $id): array => $twins[$id] ?? [], $ids))])
            ->whereIn('incident_id', array_keys($this->incidents))->get(['instance_id', 'incident_id']);
        foreach ($linkedTo as $link) {
            if (is_string($link->instance_id) && is_string($link->incident_id)) {
                $linked[$this->standIns()[$link->instance_id] ?? $link->instance_id][] = $this->incidents[$link->incident_id]->reference;
            }
        }

        $readings = $this->readings();
        $rows = [];
        foreach ($instances as $instance) {
            $vulnerability = $vulnerabilities->get($instance->vulnerability_id);
            $entity = $entities[$instance->entity_id] ?? null;
            if ($vulnerability === null || $entity === null) {
                continue;
            }
            $references = array_values(array_unique($linked[$instance->id] ?? []));
            sort($references);
            $rows[] = new VulnerabilityInstanceData(
                $instance->id,
                $instance->reference,
                self::summary($vulnerability),
                $entity,
                $references,
                array_map(static function (VulnerabilityDimension $dimension) use ($instance, $readings): VulnerabilityStateData {
                    $current = $readings->current($instance->id, $dimension);

                    return new VulnerabilityStateData(
                        $dimension,
                        $readings->value($instance->id, $dimension),
                        $current === null ? null : EstateAssertionData::fromReading($current),
                        array_map(EstateAssertionData::fromReading(...), $readings->pending($instance->id, $dimension)),
                        array_map(EstateAssertionData::fromReading(...), $readings->conflicts($instance->id, $dimension)),
                    );
                }, VulnerabilityDimension::cases()),
                $instance->created_at->toIso8601String(),
                $authors[$instance->author_id] ?? '',
            );
        }

        return $rows;
    }

    /** What every readable Instance reads, by Instance id, current and pending. Shared with the Estate overview's counts. */
    public function readings(): EstateReadings
    {
        return $this->readings ??= (new StateReadingLoader)->load(
            array_values($this->incidents),
            AssertionType::VulnerabilityState,
            function (AssertionPayload $payload): ?array {
                $about = VulnerabilityState::of($payload);

                return $about === null || $payload->subject === null ? null : [$this->standIns()[$payload->subject->id] ?? $payload->subject->id, $about->dimension, $about->value];
            },
            static fn (iterable $revisions): array => [],
        );
    }

    /** @return array<string, string> */
    private function standIns(): array
    {
        return $this->standIns ??= InstanceGroups::standIns();
    }

    public static function summary(Vulnerability $vulnerability): VulnerabilitySummaryData
    {
        $current = $vulnerability->current;
        assert($current instanceof VulnerabilityRevision);
        $payload = $current->typed();
        $cvss = $payload->cvssVector();

        return new VulnerabilitySummaryData($vulnerability->id, $vulnerability->reference, $payload->kind, $payload->identifier, $payload->title, $cvss?->baseScore(), $cvss?->severity());
    }

    /**
     * The Entity each Instance means today (merged ones followed one hop), by the Instance's stored Entity id.
     *
     * @param  list<VulnerabilityInstance>  $instances
     * @return array<string, EntityRefData>
     */
    private function entities(array $instances): array
    {
        $stored = Entity::query()->whereIn('id', array_unique(array_map(static fn (VulnerabilityInstance $i): string => $i->entity_id, $instances)))->get();
        $targets = Entity::query()->with('current')->whereIn('id', $stored->map(static fn (Entity $e): string => $e->merged_into ?? $e->id)->unique()->all())->get()->keyBy('id');

        $named = [];
        foreach ($stored as $entity) {
            $target = $targets->get($entity->merged_into ?? $entity->id);
            $current = $target?->current;
            if ($target !== null && $current instanceof EntityRevision) {
                $payload = $current->typed();
                $named[$entity->id] = new EntityRefData($target->id, $target->reference, $payload->name, $payload->kind);
            }
        }

        return $named;
    }

    /** @return Builder<VulnerabilityInstance> */
    public function onEntity(Entity $entity): Builder
    {
        return $this->visible()->whereIn('entity_id', $entity->mergedIds())->orderBy('reference_number');
    }

    /** @return Builder<VulnerabilityInstance> */
    public function ofVulnerability(Vulnerability $vulnerability): Builder
    {
        return $this->visible()->where('vulnerability_id', $vulnerability->id)->orderBy('reference_number');
    }
}
