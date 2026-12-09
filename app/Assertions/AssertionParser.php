<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Entities\Entities;
use App\Entities\Entity;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\ObservationVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use stdClass;

/**
 * Parses a proposal or revision body (decoded with `json_decode($text)`, objects not arrays) into an `AssertionPayload`, or names
 * every problem by JSON pointer. Links to an Observation or an Assertion are resolved here against the Incident: an unknown or
 * unreadable target is a pointer error, never a link to nothing. Stateless; the one door for building an Assertion from input.
 */
final class AssertionParser
{
    public const int MAX_LINKS = 200;

    public const int MAX_TECHNIQUES = 20;

    public const int MAX_DETAILS_BYTES = 65536;

    private const array FIELDS = ['type', 'statement', 'details', 'subject', 'object', 'occurred', 'mitre_techniques', 'links', 'assessment', 'reason', 'schema_version'];

    private const string INSTANT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

    /** @var array<string, list<string>> */
    private array $errors = [];

    public function __construct(private readonly AssertionSchemas $schemas, private readonly Entities $entities) {}

    /** `$revising` adds the required `based_on`: the id of the Revision the new content replaces. */
    public function parse(mixed $body, Incident $incident, Principal $by, bool $revising): ParsedAssertion
    {
        $this->errors = [];
        if (! $body instanceof stdClass) {
            return ParsedAssertion::failed(['' => ['The body must be a JSON object.']]);
        }
        foreach (array_keys((array) $body) as $field) {
            if (! in_array($field, [...self::FIELDS, ...($revising ? ['based_on'] : [])], true)) {
                $this->fail('/'.$field, 'Unknown field.');
            }
        }

        $type = AssertionType::tryFrom(is_string($body->type ?? null) ? $body->type : '');
        $type !== null || $this->fail('/type', 'Must be one of '.implode(', ', array_map(static fn (AssertionType $t): string => $t->value, AssertionType::cases())).'.');
        $statement = $this->statement($body->statement ?? null);
        $version = null;
        $details = null;
        if ($type !== null) {
            $version = $this->schemas->latest($type);
            $details = $this->details($type, $version, $body->details ?? null);
        }
        $subject = $type === null ? null : $this->entity($body->subject ?? null, '/subject', $type->subject());
        $object = $type === null ? null : $this->entity($body->object ?? null, '/object', $type->object());
        $occurred = $this->occurred($body->occurred ?? null);
        $mitre = $this->techniques($body->mitre_techniques ?? null);
        $links = $this->links($body->links ?? null, $incident, $by);
        $assessment = $this->assessment($body->assessment ?? null);
        $reason = $this->text($body->reason ?? null, '/reason', 1000, false);
        $basedOn = $revising ? $this->basedOn($body->based_on ?? null) : null;

        if ($this->errors !== [] || $type === null || $statement === null || $occurred === null) {
            return ParsedAssertion::failed($this->errors);
        }

        return ParsedAssertion::ok(new AssertionPayload($type, $version, $statement, $details, $subject, $object, $occurred, $mitre, $links), $assessment, $reason, $basedOn);
    }

    private function statement(mixed $value): ?string
    {
        return $this->text($value, '/statement', 2000, true);
    }

    private function text(mixed $value, string $pointer, int $max, bool $required): ?string
    {
        if ($value === null) {
            $required && $this->fail($pointer, 'Required.');

            return null;
        }
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > $max) {
            $this->fail($pointer, "Must be a non-empty string of at most {$max} characters.");

            return null;
        }

        return trim($value);
    }

    private function basedOn(mixed $value): ?string
    {
        if (! is_string($value) || ! Str::isUuid($value)) {
            $this->fail('/based_on', 'Required: the id of the Revision you read and are replacing.');

            return null;
        }

        return $value;
    }

    /** @return array<string, mixed>|null */
    private function details(AssertionType $type, int $version, mixed $value): ?array
    {
        if ($value !== null && ! $value instanceof stdClass) {
            $this->fail('/details', 'Must be a JSON object.');

            return null;
        }
        $text = json_encode($value ?? new stdClass, JSON_THROW_ON_ERROR);
        if (strlen($text) > self::MAX_DETAILS_BYTES) {
            $this->fail('/details', 'Too large: at most '.self::MAX_DETAILS_BYTES.' bytes of JSON.');

            return null;
        }
        foreach ($this->schemas->validate($type, $version, $value) as $pointer => $messages) {
            foreach ($messages as $message) {
                $this->fail('/details'.$pointer, $message);
            }
        }
        /** @var array<string, mixed> $tree */
        $tree = json_decode($text, true, 512, JSON_THROW_ON_ERROR);

        return $tree === [] ? null : $tree;
    }

    private function entity(mixed $value, string $pointer, Presence $presence): ?SubjectRef
    {
        if ($value === null) {
            $presence === Presence::Required && $this->fail($pointer, 'Required for this type of Assertion.');

            return null;
        }
        if ($presence === Presence::Forbidden) {
            $this->fail($pointer, 'This type of Assertion takes no '.ltrim($pointer, '/').'.');

            return null;
        }
        if (! $value instanceof stdClass || array_diff(array_keys((array) $value), ['kind', 'id']) !== []) {
            $this->fail($pointer, 'Must be {"kind": "entity", "id": "ENT-1"}.');

            return null;
        }
        $kind = SubjectKind::tryFrom(is_string($value->kind ?? null) ? $value->kind : SubjectKind::Entity->value);
        if ($kind === null) {
            $this->fail($pointer.'/kind', 'Must be `entity`.');

            return null;
        }
        $id = $value->id ?? null;
        $entity = is_string($id) ? Entity::findByIdOrReference($id) : null;
        if ($entity === null) {
            $this->fail($pointer.'/id', 'No such Entity.');

            return null;
        }

        return new SubjectRef($kind, $this->entities->canonical($entity)->id);
    }

    private function occurred(mixed $value): ?OccurredInterval
    {
        if ($value === null) {
            return new OccurredInterval;
        }
        if (! $value instanceof stdClass || array_diff(array_keys((array) $value), ['earliest', 'latest']) !== []) {
            $this->fail('/occurred', 'Must be {"earliest": ..., "latest": ...}; either may be null when unknown.');

            return null;
        }
        $earliest = $this->instant($value->earliest ?? null, '/occurred/earliest');
        $latest = $this->instant($value->latest ?? null, '/occurred/latest');
        if ($earliest !== null && $latest !== null && $earliest->greaterThan($latest)) {
            $this->fail('/occurred', 'earliest must not be after latest.');
        }

        return new OccurredInterval($earliest, $latest);
    }

    private function instant(mixed $value, string $pointer): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || preg_match(self::INSTANT, $value) !== 1) {
            $this->fail($pointer, 'Must be an ISO 8601 instant with a zone, such as 2026-10-14T03:14:00Z, or null when unknown.');

            return null;
        }

        return (new CarbonImmutable($value))->utc();
    }

    /** @return list<string> */
    private function techniques(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MAX_TECHNIQUES) {
            $this->fail('/mitre_techniques', 'Must be a list of at most '.self::MAX_TECHNIQUES.' ATT&CK technique ids such as T1021.');

            return [];
        }
        $ids = [];
        foreach ($value as $index => $id) {
            $normalised = is_string($id) ? strtoupper(trim($id)) : '';
            if (! MitreTechniques::exists($normalised)) {
                $this->fail("/mitre_techniques/{$index}", 'Not an ATT&CK Enterprise '.MitreTechniques::VERSION.' technique id.');

                continue;
            }
            $ids[$normalised] = $normalised;
        }

        return array_values($ids);
    }

    /** @return list<AssertionLink> */
    private function links(mixed $value, Incident $incident, Principal $by): array
    {
        if ($value === null) {
            return [];
        }
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MAX_LINKS) {
            $this->fail('/links', 'Must be a list of at most '.self::MAX_LINKS.' links.');

            return [];
        }
        $visibility = ObservationVisibility::of($by);
        $links = [];
        $seen = [];
        foreach ($value as $index => $item) {
            $link = $this->link($item, "/links/{$index}", $incident, $visibility);
            if ($link === null) {
                continue;
            }
            $target = (string) ($link->observationId ?? $link->assertionId);
            if (isset($seen[$target])) {
                $this->fail("/links/{$index}", 'Already linked above: one link per target (a claim cannot both support and contradict).');

                continue;
            }
            $seen[$target] = true;
            $links[] = $link;
        }

        return $links;
    }

    private function link(mixed $item, string $pointer, Incident $incident, ObservationVisibility $visibility): ?AssertionLink
    {
        if (! $item instanceof stdClass || array_diff(array_keys((array) $item), ['relation', 'observation', 'assertion', 'revision']) !== []) {
            $this->fail($pointer, 'Must be {"relation": "supports"|"contradicts", "observation": "OBS-1"} or {"relation": ..., "assertion": "AST-1", "revision": 2}.');

            return null;
        }
        $relation = LinkRelation::tryFrom(is_string($item->relation ?? null) ? $item->relation : '');
        $relation !== null || $this->fail($pointer.'/relation', 'Must be `supports` or `contradicts`.');

        if (isset($item->observation) && ! isset($item->assertion) && ! isset($item->revision)) {
            $reference = $item->observation;
            $observation = is_string($reference)
                ? $visibility->scope(Observation::query())->where('observations.incident_id', $incident->id)->whereIdOrReference($reference)->first()
                : null;
            if ($observation === null) {
                $this->fail($pointer.'/observation', 'No such Observation on this Incident.');

                return null;
            }
            if ($observation->retraction()->exists()) {
                $this->fail($pointer.'/observation', 'This Observation was retracted: it cannot support or contradict a claim. Drop the link and reassess.');

                return null;
            }

            return $relation === null ? null : AssertionLink::toObservation($relation, $observation->id);
        }
        if (isset($item->assertion, $item->revision) && ! isset($item->observation)) {
            $assertion = is_string($item->assertion) ? Assertion::query()->where('incident_id', $incident->id)->whereIdOrReference($item->assertion)->first() : null;
            if ($assertion === null) {
                $this->fail($pointer.'/assertion', 'No such Assertion on this Incident.');

                return null;
            }
            $revision = is_int($item->revision) ? AssertionRevision::query()->where('record_id', $assertion->id)->where('number', $item->revision)->first() : null;
            if ($revision === null) {
                $this->fail($pointer.'/revision', 'Name the number of an existing Revision of that Assertion.');

                return null;
            }

            return $relation === null ? null : AssertionLink::toRevision($relation, $assertion->id, $revision->id);
        }

        $this->fail($pointer, 'Name an Observation (`observation`) or a Revision of an Assertion (`assertion` and `revision`), not both.');

        return null;
    }

    private function assessment(mixed $value): ?NewAssessment
    {
        if ($value === null) {
            return null;
        }
        if (! $value instanceof stdClass || array_diff(array_keys((array) $value), ['confidence', 'rationale', 'method']) !== []) {
            $this->fail('/assessment', 'Must be {"confidence": "unknown"|"low"|"medium"|"high", "rationale": "...", "method": "analyst"|"model"|"heuristic"}.');

            return null;
        }

        return $this->newAssessment($value, '/assessment');
    }

    /** An Assessment body (also the whole body of the assessments endpoint); records each problem under `$prefix`. */
    public function newAssessment(stdClass $value, string $prefix = ''): ?NewAssessment
    {
        $confidence = Confidence::tryFrom(is_string($value->confidence ?? null) ? $value->confidence : '');
        $confidence !== null || $this->fail($prefix.'/confidence', 'Must be unknown, low, medium or high.');
        $method = AssessmentMethod::tryFrom(is_string($value->method ?? null) ? $value->method : '');
        $method !== null || $this->fail($prefix.'/method', 'Must be analyst, model or heuristic.');
        $rationale = $this->text($value->rationale ?? null, $prefix.'/rationale', 2000, true);

        return $confidence === null || $method === null || $rationale === null ? null : new NewAssessment($confidence, $rationale, $method);
    }

    /**
     * An Assessment body for the assessments endpoint: `{based_on, confidence, rationale, method}`.
     *
     * @return array{NewAssessment|null, string|null, array<string, list<string>>}
     */
    public function parseAssessment(mixed $body): array
    {
        $this->errors = [];
        if (! $body instanceof stdClass) {
            return [null, null, ['' => ['The body must be a JSON object.']]];
        }
        foreach (array_keys((array) $body) as $field) {
            if (! in_array($field, ['based_on', 'confidence', 'rationale', 'method', 'schema_version'], true)) {
                $this->fail('/'.$field, 'Unknown field.');
            }
        }
        $basedOn = $this->basedOn($body->based_on ?? null);
        $assessment = $this->newAssessment($body);

        return [$this->errors === [] ? $assessment : null, $basedOn, $this->errors];
    }

    /**
     * A withdrawal body: `{based_on, reason?}`.
     *
     * @return array{string|null, string|null, array<string, list<string>>}
     */
    public function parseWithdrawal(mixed $body): array
    {
        $this->errors = [];
        if (! $body instanceof stdClass) {
            return [null, null, ['' => ['The body must be a JSON object.']]];
        }
        foreach (array_keys((array) $body) as $field) {
            if (! in_array($field, ['based_on', 'reason', 'schema_version'], true)) {
                $this->fail('/'.$field, 'Unknown field.');
            }
        }
        $basedOn = $this->basedOn($body->based_on ?? null);
        $reason = $this->text($body->reason ?? null, '/reason', 1000, false);

        return [$basedOn, $reason, $this->errors];
    }

    private function fail(string $pointer, string $message): void
    {
        $this->errors[$pointer][] = $message;
    }
}
