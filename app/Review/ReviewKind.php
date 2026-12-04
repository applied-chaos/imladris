<?php

declare(strict_types=1);

namespace App\Review;

use App\Citations\ClaimType;
use App\Findings\Finding;
use App\Findings\Support\NodeKind;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Record;
use App\ReferenceData\ReferenceLink;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The records a person reviews, each with its code prefix. */
#[TypeScript]
enum ReviewKind: string
{
    case Finding = 'finding';
    case Relationship = 'relationship';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';
    case Observation = 'observation';
    case Event = 'event';
    case ClockSkew = 'clock_skew';

    /** @return class-string<Record> */
    public function model(): string
    {
        return match ($this) {
            self::Finding => Finding::class,
            self::Relationship => Relationship::class,
            self::Verdict => Verdict::class,
            self::ReferenceLink => ReferenceLink::class,
            self::Observation => Observation::class,
            self::Event => Event::class,
            self::ClockSkew => ClockSkew::class,
        };
    }

    /** The plain name people see. */
    public function label(): string
    {
        return match ($this) {
            self::Finding => 'Finding',
            self::Relationship => 'Relationship',
            self::Verdict => 'Verdict',
            self::ReferenceLink => 'Reference Link',
            self::Observation => 'Observation',
            self::Event => 'Event',
            self::ClockSkew => 'Clock Skew',
        };
    }

    /** What the record says, for lists; null when the record has no text of its own. */
    public function describe(Record $record): ?string
    {
        return match (true) {
            $record instanceof Finding => $record->statement,
            $record instanceof Observation => $record->name,
            $record instanceof Event => $record->description,
            $record instanceof ClockSkew => $record->label(),
            default => null,
        };
    }

    public function nodeKind(): NodeKind
    {
        return match ($this) {
            self::Finding => NodeKind::Finding,
            self::Relationship => NodeKind::Relationship,
            self::Verdict => NodeKind::Verdict,
            self::ReferenceLink => NodeKind::ReferenceLink,
            self::Observation => NodeKind::Observation,
            self::Event => NodeKind::Event,
            self::ClockSkew => NodeKind::ClockSkew,
        };
    }

    public function claimType(): ClaimType
    {
        return match ($this) {
            self::Finding => ClaimType::Finding,
            self::Relationship => ClaimType::Relationship,
            self::Verdict => ClaimType::Verdict,
            self::ReferenceLink => ClaimType::ReferenceLink,
            self::Observation => ClaimType::Observation,
            self::Event => ClaimType::Event,
            self::ClockSkew => ClaimType::ClockSkew,
        };
    }

    /** Observations stand on what was seen, and a Clock Skew always carries its own Citation, so accepting either does not need Support. */
    public function needsSupport(): bool
    {
        return $this !== self::Observation && $this !== self::ClockSkew;
    }

    /** The kind a code belongs to, or null when no reviewable record has such a prefix. */
    public static function forCode(string $code): ?self
    {
        $prefix = strtok($code, '-');
        $observationPrefixes = array_map(static fn (Kind $k): string => $k->prefix(), Kind::cases());

        return match (true) {
            $prefix === 'FD' => self::Finding,
            $prefix === 'RL' => self::Relationship,
            $prefix === 'VD' => self::Verdict,
            $prefix === 'LK' => self::ReferenceLink,
            $prefix === 'EVT' => self::Event,
            $prefix === 'CS' => self::ClockSkew,
            in_array($prefix, $observationPrefixes, true) => self::Observation,
            default => null,
        };
    }
}
