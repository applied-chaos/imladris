<?php

declare(strict_types=1);

namespace App\Tags;

use App\Actions\CourseOfAction;
use App\Evidence\Evidence;
use App\Findings\Finding;
use App\Indicators\Indicator;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Record;
use App\ReferenceData\ReferenceLink;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use InvalidArgumentException;

/** The record types that can carry Tags; Reference Data items are system-wide and cannot. */
enum Taggable: string
{
    case Event = 'event';
    case Observation = 'observation';
    case Finding = 'finding';
    case Indicator = 'indicator';
    case CourseOfAction = 'course_of_action';
    case Relationship = 'relationship';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';
    case Evidence = 'evidence';
    case ClockSkew = 'clock_skew';

    /** @return class-string<Record> */
    public function model(): string
    {
        return match ($this) {
            self::Event => Event::class,
            self::Observation => Observation::class,
            self::Finding => Finding::class,
            self::Indicator => Indicator::class,
            self::CourseOfAction => CourseOfAction::class,
            self::Relationship => Relationship::class,
            self::Verdict => Verdict::class,
            self::ReferenceLink => ReferenceLink::class,
            self::Evidence => Evidence::class,
            self::ClockSkew => ClockSkew::class,
        };
    }

    public function segment(): string
    {
        return match ($this) {
            self::Event => 'events',
            self::Observation => 'observations',
            self::Finding => 'findings',
            self::Indicator => 'indicators',
            self::CourseOfAction => 'actions',
            self::Relationship => 'relationships',
            self::Verdict => 'verdicts',
            self::ReferenceLink => 'reference-links',
            self::Evidence => 'evidence',
            self::ClockSkew => 'clock-skews',
        };
    }

    public function codePattern(): string
    {
        return match ($this) {
            self::Event => 'EVT-\d+',
            self::Observation => '[A-Z]{2}-\d+',
            self::Finding => 'FD-\d+',
            self::Indicator => 'IN-\d+',
            self::CourseOfAction => 'CA-\d+',
            self::Relationship => 'RL-\d+',
            self::Verdict => 'VD-\d+',
            self::ReferenceLink => 'LK-\d+',
            self::Evidence => 'EV-\d+',
            self::ClockSkew => 'CS-\d+',
        };
    }

    public static function fromSegment(string $segment): self
    {
        foreach (self::cases() as $case) {
            if ($case->segment() === $segment) {
                return $case;
            }
        }

        throw new InvalidArgumentException("No taggable type at {$segment}.");
    }

    /** The type a code belongs to: every specific prefix first, any other two-letter prefix is an Observation. */
    public static function forCode(string $code): ?self
    {
        foreach (self::cases() as $case) {
            if ($case !== self::Observation && preg_match('/^'.$case->codePattern().'$/', $code) === 1) {
                return $case;
            }
        }

        return preg_match('/^'.self::Observation->codePattern().'$/', $code) === 1 ? self::Observation : null;
    }

    public static function of(Record $record): self
    {
        foreach (self::cases() as $case) {
            if ($record instanceof ($case->model())) {
                return $case;
            }
        }

        throw new InvalidArgumentException($record::class.' cannot be tagged.');
    }
}
