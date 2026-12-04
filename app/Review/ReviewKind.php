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
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The records a person reviews. A ticket adding a claim record adds its case here, with a prefix. */
#[TypeScript]
enum ReviewKind: string
{
    case Finding = 'finding';
    case Relationship = 'relationship';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';
    case Observation = 'observation';

    /** @return class-string<Record> */
    public function model(): string
    {
        return match ($this) {
            self::Finding => Finding::class,
            self::Relationship => Relationship::class,
            self::Verdict => Verdict::class,
            self::ReferenceLink => ReferenceLink::class,
            self::Observation => Observation::class,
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
        };
    }

    /** Observations stand on what was seen, so accepting one does not need Evidence. */
    public function needsSupport(): bool
    {
        return $this !== self::Observation;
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
            in_array($prefix, $observationPrefixes, true) => self::Observation,
            default => null,
        };
    }
}
