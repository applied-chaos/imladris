<?php

declare(strict_types=1);

namespace App\Filters;

use App\Actions\ActionFilters;
use App\Evidence\EvidenceFilters;
use App\Findings\FindingFilters;
use App\Indicators\IndicatorFilters;
use App\Models\Principal;
use App\Observations\ObservationFilters;
use App\Observations\RelationshipFilters;
use App\Observations\VerdictFilters;
use App\Records\Listing;
use App\Review\ReviewFilters;
use App\Review\ReviewKind;

/** The lists a saved filter can belong to. Timeline keeps structured filters; every other list saves a grammar string. */
enum FilterList: string
{
    case Timeline = 'timeline';
    case Observations = 'observations';
    case Findings = 'findings';
    case Evidence = 'evidence';
    case Indicators = 'indicators';
    case Actions = 'actions';
    case Relationships = 'relationships';
    case Verdicts = 'verdicts';
    case Review = 'review';
    case Records = 'records';

    public function usesGrammar(): bool
    {
        return $this !== self::Timeline;
    }

    /**
     * Checks a grammar string against the registry the list itself uses.
     *
     * @throws FilterException
     */
    public function check(string $query, Principal $viewer): void
    {
        $this === self::Review ? $this->checkReview($query) : $this->registry($viewer)?->check($query);
    }

    /**
     * The fields the list's registry understands, for autocomplete and help. The Review queue's are those of every kind.
     *
     * @return list<FilterField>
     */
    public function fields(Principal $viewer): array
    {
        if ($this !== self::Review) {
            return $this->registry($viewer)?->fields() ?? [];
        }
        $byName = [];
        foreach (ReviewKind::cases() as $kind) {
            foreach (ReviewFilters::registry($kind)->fields() as $field) {
                $byName[$field->name] ??= $field;
            }
        }

        return array_values($byName);
    }

    /** Null for the Timeline (structured filters) and the Review queue (one registry per kind). */
    private function registry(Principal $viewer): ?FilterRegistry
    {
        return match ($this) {
            self::Timeline, self::Review => null,
            self::Observations => ObservationFilters::registry(),
            self::Findings => FindingFilters::registry(static fn (): array => []),
            self::Evidence => EvidenceFilters::registry($viewer),
            self::Indicators => IndicatorFilters::registry(),
            self::Actions => ActionFilters::registry(),
            self::Relationships => RelationshipFilters::registry(),
            self::Verdicts => VerdictFilters::registry(),
            self::Records => Listing::registry(),
        };
    }

    /** The queue is one query per kind, so a filter is fine when at least one kind's registry takes it. */
    private function checkReview(string $query): void
    {
        $failures = [];
        foreach (ReviewKind::cases() as $kind) {
            try {
                ReviewFilters::registry($kind)->check($query);

                return;
            } catch (FilterException $e) {
                $failures[] = $e;
            }
        }
        throw $failures[0];
    }
}
