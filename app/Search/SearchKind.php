<?php

declare(strict_types=1);

namespace App\Search;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a search result is. Add a case when a new record type becomes searchable, then give it an arm in `searchedBy` and a reader in `Search`.
 */
#[TypeScript]
enum SearchKind: string
{
    case Incident = 'incident';
    case Evidence = 'evidence';
    case Observation = 'observation';
    case Assertion = 'assertion';
    case Action = 'action';
    case Entity = 'entity';
    case Investigation = 'investigation';
    case Vulnerability = 'vulnerability';

    /** Position among results with the same rank, so ordering is total. */
    public function order(): int
    {
        return match ($this) {
            self::Incident => 0,
            self::Entity => 1,
            self::Observation => 2,
            self::Assertion => 3,
            self::Action => 4,
            self::Evidence => 5,
            self::Investigation => 6,
            self::Vulnerability => 7,
        };
    }

    /**
     * Whether a search with this filter can return records of this kind: a kind that has no text index, no time or no link to an
     * Entity is left out rather than shown for a filter it cannot honour. A reference or UUID lookup reaches every kind.
     */
    public function searchedBy(SearchFilter $filter): bool
    {
        if ($filter->kind !== null && $filter->kind !== $this) {
            return false;
        }
        if ($filter->lookup !== null) {
            return ! in_array($this, [self::Entity, self::Vulnerability], true) || $filter->incident === null;
        }

        return match ($this) {
            self::Incident, self::Investigation => false,
            self::Observation => ! $filter->assertionOnly(),
            self::Assertion => true,
            self::Action => $filter->text === null && ! $filter->assertionOnly(),
            self::Evidence => ! $filter->narrowsRecords() && $filter->identifier === null,
            self::Vulnerability => $filter->text !== null && ! $filter->narrowsRecords() && $filter->incident === null && $filter->identifier === null,
            self::Entity => ! $filter->narrowsRecords() && $filter->incident === null && ($filter->text !== null) !== ($filter->identifier !== null),
        };
    }
}
