<?php

declare(strict_types=1);

namespace App\Observations;

use App\Entities\Entities;
use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Evidence\EvidenceVisibility;
use App\Evidence\Reference;
use App\Evidence\ReferenceKind;
use App\Incidents\Incident;
use App\Ocsf\EventValidator;
use App\Ocsf\OcsfIssue;
use App\Purges\Frozen;
use App\Timeline\Track;
use Carbon\CarbonImmutable;
use DateTimeZone;
use stdClass;
use Throwable;

/**
 * Parses one submitted Observation (decoded with `json_decode($text)`, objects not arrays) into a `Submission`, or
 * names every problem by JSON pointer (ADR 0049, 0046).
 */
final class ObservationParser
{
    public const int MAX_CITATIONS = 50;

    public const int MAX_ENTITIES = 50;

    public const int MAX_CONTENT_BYTES = 262144;

    private const array FIELDS = ['kind', 'summary', 'event', 'source_fields', 'occurred', 'evidence', 'provenance', 'entities', 'schema_version', 'track'];

    private const array OCCURRED_FIELDS = ['earliest', 'latest', 'source_timestamp', 'source_timezone', 'timezone_assumed', 'recorded_at', 'discovered_at'];

    private const string INSTANT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

    /** @var array<string, list<string>> */
    private array $errors = [];

    public function __construct(private readonly EventValidator $events, private readonly Entities $entities) {}

    public function parse(mixed $item, Incident $incident, EvidenceVisibility $visibility): ParsedObservation
    {
        $this->errors = [];
        if (! $item instanceof stdClass) {
            return ParsedObservation::failed(['' => ['Each Observation must be a JSON object.']]);
        }
        foreach (array_keys((array) $item) as $field) {
            if (! in_array($field, self::FIELDS, true)) {
                $this->fail('/'.$field, 'Unknown field.');
            }
        }

        $kind = ObservationKind::tryFrom(is_string($item->kind ?? null) ? $item->kind : '');
        if ($kind === null) {
            $this->fail('/kind', 'Must be `ocsf` (an OCSF 1.10.0 event) or `other` (a source nobody has mapped).');
        }
        $summary = $this->summary($item->summary ?? null, $kind === ObservationKind::Other);
        $sourceFields = $this->content($item->source_fields ?? null, '/source_fields', 'The source fields exactly as the source wrote them');
        [$event, $classUid, $warnings] = match ($kind) {
            ObservationKind::Ocsf => $this->event($item->event ?? null),
            ObservationKind::Other => $this->noEvent($item->event ?? null),
            null => [null, null, []],
        };
        $time = $this->time($item->occurred ?? null, $event);
        $evidence = $this->evidence($item->evidence ?? null, $incident, $visibility);
        [$method, $tool, $toolVersion] = $this->provenance($item->provenance ?? null);
        $entities = $this->links($item->entities ?? null);
        $track = $this->track($item->track ?? null);

        if ($this->errors !== [] || $kind === null || $time === null || $method === null || $tool === null || $sourceFields === null) {
            return ParsedObservation::failed($this->errors);
        }

        return ParsedObservation::ok(new Submission($incident, $kind, $classUid, $summary, $event?->text, $sourceFields, $time, $evidence, $method, $tool, $toolVersion, $entities, $warnings, $track));
    }

    private function track(mixed $value): ?Track
    {
        if ($value === null) {
            return null;
        }
        $track = is_string($value) ? Track::tryFrom($value) : null;
        $track === null && $this->fail('/track', 'Must be one of: '.implode(', ', array_map(static fn (Track $t): string => $t->value, Track::cases())).'.');

        return $track;
    }

    private function summary(mixed $value, bool $required): ?string
    {
        if ($value === null) {
            $required && $this->fail('/summary', 'Required for `other`: one line saying what the source recorded.');

            return null;
        }
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 500) {
            $this->fail('/summary', 'Must be a non-empty string of at most 500 characters.');

            return null;
        }

        return trim($value);
    }

    /** The canonical text of a non-empty JSON object, or null after recording why not. */
    private function content(mixed $value, string $pointer, string $what): ?string
    {
        if (! $value instanceof stdClass || (array) $value === []) {
            $this->fail($pointer, "{$what} must be a non-empty JSON object.");

            return null;
        }
        $text = Canonical::encode($value);
        if (strlen($text) > self::MAX_CONTENT_BYTES) {
            $this->fail($pointer, 'Too large: at most '.self::MAX_CONTENT_BYTES.' bytes of JSON.');

            return null;
        }

        return $text;
    }

    /** @return array{null, null, list<never>} */
    private function noEvent(mixed $event): array
    {
        $event === null || $this->fail('/event', 'An `other` Observation has no event: send a summary and the source fields.');

        return [null, null, []];
    }

    /** @return array{EventContent|null, int|null, list<OcsfIssue>} */
    private function event(mixed $event): array
    {
        if ($event === null) {
            $this->fail('/event', 'Required for `ocsf`: an OCSF 1.10.0 event object.');

            return [null, null, []];
        }
        $report = $this->events->validate($event);
        foreach ($report->errors as $issue) {
            $this->fail('/event'.$issue->pointer, $issue->text());
        }
        if (! $report->valid() || $report->class === null || ! $event instanceof stdClass) {
            return [null, null, []];
        }
        $text = Canonical::encode($event);
        if (strlen($text) > self::MAX_CONTENT_BYTES) {
            $this->fail('/event', 'Too large: at most '.self::MAX_CONTENT_BYTES.' bytes of JSON.');

            return [null, null, []];
        }

        return [new EventContent($text, is_int($event->time ?? null) ? $event->time : null), $report->class->uid, $report->warnings];
    }

    private function time(mixed $occurred, ?EventContent $event): ?OccurredTime
    {
        if ($occurred !== null && ! $occurred instanceof stdClass) {
            $this->fail('/occurred', 'Must be an object.');

            return null;
        }
        $occurred ??= new stdClass;
        foreach (array_keys((array) $occurred) as $field) {
            in_array($field, self::OCCURRED_FIELDS, true) || $this->fail("/occurred/{$field}", 'Unknown field.');
        }

        $earliest = $this->instant($occurred->earliest ?? null, '/occurred/earliest');
        $latest = $this->instant($occurred->latest ?? null, '/occurred/latest');
        $recorded = $this->instant($occurred->recorded_at ?? null, '/occurred/recorded_at');
        $discovered = $this->instant($occurred->discovered_at ?? null, '/occurred/discovered_at');
        $text = $this->text($occurred->source_timestamp ?? null, '/occurred/source_timestamp', 1000);
        $zone = $this->text($occurred->source_timezone ?? null, '/occurred/source_timezone', 64);
        $assumed = $occurred->timezone_assumed ?? null;

        if ($earliest !== null && $latest !== null && $earliest->greaterThan($latest)) {
            $this->fail('/occurred/earliest', 'Must not be after `latest`.');
        }
        if ($zone !== null && ! self::zone($zone)) {
            $this->fail('/occurred/source_timezone', 'Must be an IANA zone name such as Europe/London, UTC or an offset such as +01:00.');
        }
        if ($assumed !== null && ! is_bool($assumed)) {
            $this->fail('/occurred/timezone_assumed', 'Must be true (you assumed the zone) or false (the source stated it).');
        }
        if ($zone !== null && ! is_bool($assumed)) {
            $this->fail('/occurred/timezone_assumed', 'Say whether the zone was stated by the source (false) or assumed (true).');
        }
        if (($zone !== null || $assumed !== null) && $text === null) {
            $this->fail('/occurred/source_timestamp', 'Needed to say which timestamp the zone belongs to: send the original text exactly as written.');
        }

        // The event's own `time` (epoch milliseconds) is optional. With no interval at all it is taken as exact; otherwise it must sit inside it.
        $eventTime = $event?->time === null ? null : $this->epoch($event->time);
        if ($event?->time !== null && $eventTime === null) {
            $this->fail('/event/time', 'Is not a usable epoch millisecond timestamp.');
        }
        if ($eventTime !== null) {
            if ($earliest === null && $latest === null) {
                [$earliest, $latest] = [$eventTime, $eventTime];
            } elseif (($earliest !== null && $eventTime->lessThan($earliest)) || ($latest !== null && $eventTime->greaterThan($latest))) {
                $this->fail('/event/time', 'Must fall within `occurred.earliest` and `occurred.latest`: the envelope interval is authoritative.');
            }
        }

        return new OccurredTime($earliest, $latest, $text, $zone, is_bool($assumed) ? $assumed : null, $recorded, $discovered);
    }

    private function instant(mixed $value, string $pointer): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || preg_match(self::INSTANT, $value) !== 1) {
            $this->fail($pointer, 'Must be an ISO 8601 date-time with a zone, such as 2026-10-14T02:14:07Z.');

            return null;
        }
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            $this->fail($pointer, 'Is not a real date and time.');

            return null;
        }
    }

    private function epoch(int $milliseconds): ?CarbonImmutable
    {
        return $milliseconds >= 0 && $milliseconds <= 253402300799999 ? CarbonImmutable::createFromTimestampMsUTC($milliseconds) : null;
    }

    private function text(mixed $value, string $pointer, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || $value === '' || mb_strlen($value) > $max) {
            $this->fail($pointer, "Must be a non-empty string of at most {$max} characters.");

            return null;
        }

        return $value;
    }

    private static function zone(string $zone): bool
    {
        return in_array($zone, DateTimeZone::listIdentifiers(), true) || $zone === 'UTC' || preg_match('/^[+-]\d{2}:\d{2}$/', $zone) === 1;
    }

    /** @return list<EvidenceCitation> */
    private function evidence(mixed $list, Incident $incident, EvidenceVisibility $visibility): array
    {
        if (! is_array($list) || $list === [] || count($list) > self::MAX_CITATIONS) {
            $this->fail('/evidence', 'Cite 1 to '.self::MAX_CITATIONS.' places in Evidence: [{"item": "EVD-1", "reference": "lines:10-12"}].');

            return [];
        }
        $citations = [];
        $items = [];
        foreach (array_values($list) as $index => $cite) {
            $at = "/evidence/{$index}";
            if (! $cite instanceof stdClass) {
                $this->fail($at, 'Must be an object with `item` and `reference`.');

                continue;
            }
            $ref = $cite->item ?? null;
            $text = $cite->reference ?? null;
            $reference = is_string($text) ? Reference::parse($text) : null;
            $reference !== null || $this->fail("{$at}/reference", 'Must be bytes:<first>-<last> (from 0), lines:<first>-<last> (from 1) or record:<id>.');
            if (! is_string($ref) || $ref === '') {
                $this->fail("{$at}/item", 'Must be the Evidence Item reference (EVD-1) or id.');

                continue;
            }
            $item = $items[$ref] ??= EvidenceItem::query()->where('incident_id', $incident->id)->whereIdOrReference($ref)->first();
            if (! $item instanceof EvidenceItem || ! $visibility->canSee($item)) {
                $this->fail("{$at}/item", "No Evidence Item {$ref} on this Incident.");

                continue;
            }
            if ($item->state === EvidenceState::Failed) {
                $this->fail("{$at}/item", "{$item->reference} failed verification: its bytes are not what was claimed, so it cannot be cited.");

                continue;
            }
            if (Frozen::evidenceItem($item)) {
                $this->fail("{$at}/item", "{$item->reference} is purged or being purged and cannot be cited.");

                continue;
            }
            if ($reference !== null && $reference->kind === ReferenceKind::Bytes && $item->actual_size !== null && $reference->last >= $item->actual_size) {
                $this->fail("{$at}/reference", "Ends past the {$item->actual_size} bytes of {$item->reference}.");

                continue;
            }
            $reference === null || $citations[] = new EvidenceCitation($item, $reference);
        }

        return $citations;
    }

    /** @return array{ExtractionMethod|null, string|null, string|null} */
    private function provenance(mixed $provenance): array
    {
        if (! $provenance instanceof stdClass) {
            $this->fail('/provenance', 'Required: {"method": "parser|manual|model", "tool": "name", "tool_version": "1.2"}.');

            return [null, null, null];
        }
        $method = ExtractionMethod::tryFrom(is_string($provenance->method ?? null) ? $provenance->method : '');
        $method !== null || $this->fail('/provenance/method', 'Must be parser, manual or model.');
        $tool = $this->text($provenance->tool ?? null, '/provenance/tool', 255);
        $tool !== null || isset($this->errors['/provenance/tool']) || $this->fail('/provenance/tool', 'Required: what produced this Observation (the extracting tool, not the source product).');
        $version = $this->text($provenance->tool_version ?? null, '/provenance/tool_version', 100);

        return [$method, $tool, $version];
    }

    /** @return list<EntityLink> */
    private function links(mixed $list): array
    {
        if ($list === null) {
            return [];
        }
        if (! is_array($list) || count($list) > self::MAX_ENTITIES) {
            $this->fail('/entities', 'Must be a list of at most '.self::MAX_ENTITIES.' Entity links.');

            return [];
        }
        $links = [];
        foreach (array_values($list) as $index => $link) {
            $at = "/entities/{$index}";
            $ref = $link instanceof stdClass ? ($link->entity ?? null) : null;
            $entity = is_string($ref) && $ref !== '' ? Entity::findByIdOrReference($ref) : null;
            if (! $entity instanceof Entity) {
                $this->fail("{$at}/entity", 'No such Entity: register or resolve it first (POST /api/v1/entities).');

                continue;
            }
            $role = $link instanceof stdClass ? $this->text($link->role ?? null, "{$at}/role", 100) : null;
            $canonical = $this->entities->canonical($entity);
            $links[$canonical->id.'|'.$role] = new EntityLink($canonical, $role);
        }

        return array_values($links);
    }

    private function fail(string $pointer, string $message): void
    {
        $this->errors[$pointer][] = $message;
    }
}
