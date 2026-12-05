<?php

declare(strict_types=1);

namespace App\Records;

use App\Evidence\Evidence;
use App\Review\ReviewKind;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Every record type that carries TLP and PAP: Evidence and each reviewable claim. A new `ReviewKind` needs a case here (the test enforces it). */
#[TypeScript]
enum MarkedType: string
{
    case Evidence = 'evidence';
    case Finding = 'finding';
    case Relationship = 'relationship';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';
    case Observation = 'observation';
    case Event = 'event';
    case ClockSkew = 'clock_skew';
    case CourseOfAction = 'course_of_action';
    case Indicator = 'indicator';

    public static function ofKind(ReviewKind $kind): self
    {
        return self::from($kind->value);
    }

    public function kind(): ?ReviewKind
    {
        return ReviewKind::tryFrom($this->value);
    }

    /** @return class-string<Record> */
    public function model(): string
    {
        return $this->kind()?->model() ?? Evidence::class;
    }

    public function label(): string
    {
        return $this->kind()?->label() ?? 'Evidence';
    }

    public function describe(Record $record): ?string
    {
        return $record instanceof Evidence ? $record->title : $this->kind()?->describe($record);
    }
}
