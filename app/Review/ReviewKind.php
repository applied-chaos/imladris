<?php

declare(strict_types=1);

namespace App\Review;

use App\Actions\CourseOfAction;
use App\Citations\ClaimType;
use App\Findings\Finding;
use App\Findings\Support\NodeKind;
use App\Indicators\Indicator;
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
    case CourseOfAction = 'course_of_action';
    case Indicator = 'indicator';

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
            self::CourseOfAction => CourseOfAction::class,
            self::Indicator => Indicator::class,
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
            self::CourseOfAction => 'Course of Action',
            self::Indicator => 'Indicator',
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
            $record instanceof CourseOfAction => $record->name,
            $record instanceof Indicator => $record->name,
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
            self::CourseOfAction => NodeKind::CourseOfAction,
            self::Indicator => NodeKind::Indicator,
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
            self::CourseOfAction => ClaimType::CourseOfAction,
            self::Indicator => ClaimType::Indicator,
        };
    }

    /**
     * Observations stand on what was seen, and a Clock Skew always carries its own Citation, so accepting either does not need Support.
     * A Course of Action asks the record: only one that says it is done claims a fact (ADR 0032).
     */
    public function needsSupport(Record $record): bool
    {
        return match ($this) {
            self::Observation, self::ClockSkew => false,
            self::CourseOfAction => $record instanceof CourseOfAction && $record->claimsAFact(),
            default => true,
        };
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
            $prefix === 'CA' => self::CourseOfAction,
            $prefix === 'IN' => self::Indicator,
            in_array($prefix, $observationPrefixes, true) => self::Observation,
            default => null,
        };
    }
}
