<?php

declare(strict_types=1);

namespace App\Redactions;

use App\Assertions\Assertion;
use App\Models\Principal;
use App\Purges\Purge;
use App\Records\StaleRecord;
use App\Reports\PublishedReport;
use App\Support\Scalar;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** The writer of redaction reviews: a Purge opens them, a Reviewer clears them. Both are safe to repeat. */
final class RedactionReviews
{
    /**
     * Queue the Assertions that rest, directly or through other Assertions, on these Observations, and the Published Reports that name
     * any of them, for review. Observations whose content a Purge removed (or whose Evidence it removed) can still be quoted by an Assertion's
     * statement or a report; the statements stay readable, so a Reviewer decides whether any needs revising.
     *
     * @param  list<string>  $observationIds
     */
    public function queue(Purge $purge, string $incidentId, array $observationIds): void
    {
        if ($observationIds === []) {
            return;
        }

        $assertions = $this->dependents($incidentId, $observationIds);
        foreach ($assertions as $id => $reference) {
            $this->open($purge, $incidentId, RedactionSubject::Assertion, $id, $reference);
        }
        if ($assertions === []) {
            return;
        }

        $pattern = '\y('.implode('|', array_map(preg_quote(...), array_values($assertions))).')\y';
        foreach (PublishedReport::query()->where('incident_id', $incidentId)->whereRaw('markdown ~ ?', [$pattern])->get() as $report) {
            $this->open($purge, $incidentId, RedactionSubject::PublishedReport, $report->id, $report->reference);
        }
    }

    /** Clearing a cleared review changes nothing. */
    public function clear(RedactionReview $review, string $note, Principal $by): RedactionReview
    {
        try {
            return $review->cleared_at !== null ? $review : $review->change($review->version, ['cleared_at' => Date::now(), 'cleared_by' => $by->id, 'note' => $note], $by);
        } catch (StaleRecord $stale) {
            return $stale->current instanceof RedactionReview && $stale->current->cleared_at !== null ? $stale->current : throw $stale;
        }
    }

    /**
     * @param  list<string>  $observationIds
     * @return array<string, string> Assertion id to reference, for every Assertion of the Incident resting on them
     */
    private function dependents(string $incidentId, array $observationIds): array
    {
        $found = [];
        $frontier = DB::table('assertion_links as l')->join('assertions as a', 'a.id', '=', 'l.assertion_id')
            ->where('a.incident_id', $incidentId)->whereIn('l.target_observation_id', $observationIds)->distinct()->pluck('l.assertion_id')->all();
        while ($frontier !== []) {
            foreach ($frontier as $id) {
                $found[Scalar::string($id)] = true;
            }
            $frontier = array_values(array_filter(
                DB::table('assertion_links as l')->join('assertions as a', 'a.id', '=', 'l.assertion_id')
                    ->where('a.incident_id', $incidentId)->whereIn('l.target_assertion_id', array_keys($found))->distinct()->pluck('l.assertion_id')->all(),
                static fn (mixed $id): bool => ! isset($found[Scalar::string($id)]),
            ));
        }
        if ($found === []) {
            return [];
        }

        $references = [];
        foreach (Assertion::query()->whereIn('id', array_keys($found))->get() as $assertion) {
            $references[$assertion->id] = $assertion->reference;
        }

        return $references;
    }

    private function open(Purge $purge, string $incidentId, RedactionSubject $type, string $subjectId, string $reference): void
    {
        $exists = RedactionReview::query()->where('subject_type', $type->value)->where('subject_id', $subjectId)->where('purge_id', $purge->id)->exists();
        if ($exists) {
            return;
        }
        try {
            RedactionReview::query()->create([
                'incident_id' => $incidentId,
                'subject_type' => $type,
                'subject_id' => $subjectId,
                'subject_reference' => $reference,
                'purge_id' => $purge->id,
                'purged_reference' => $purge->subject_reference,
                'author_id' => $purge->requested_by,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A second run of the same Purge got there first.
        }
    }
}
