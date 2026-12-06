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
        match ($this) {
            self::Timeline => null,
            self::Observations => ObservationFilters::registry()->check($query),
            self::Findings => FindingFilters::registry(static fn (): array => [])->check($query),
            self::Evidence => EvidenceFilters::registry($viewer)->check($query),
            self::Indicators => IndicatorFilters::registry()->check($query),
            self::Actions => ActionFilters::registry()->check($query),
            self::Relationships => RelationshipFilters::registry()->check($query),
            self::Verdicts => VerdictFilters::registry()->check($query),
            self::Review => $this->checkReview($query),
            self::Records => Listing::registry()->check($query),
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
