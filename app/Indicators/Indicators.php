<?php

declare(strict_types=1);

namespace App\Indicators;

use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Findings\CitationTarget;
use App\Findings\FindingCitation;
use App\Http\CodedConflict;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Records\Codes;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use App\ReferenceData\ReferenceItems;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording Indicators, their links and Citations (ADR 0033). */
final class Indicators
{
    public function __construct(private readonly Citations $citations, private readonly ReferenceItems $items) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): Indicator
    {
        return Indicator::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Indicator not found');
    }

    /**
     * @throws ValidationException
     * @throws CodedConflict
     */
    public function record(Incident $incident, NewIndicator $new, Principal $author): Indicator
    {
        $pattern = PatternCheck::canonical($new->patternType, $new->pattern);

        return DB::transaction(function () use ($incident, $new, $author, $pattern): Indicator {
            $from = $new->validFrom ?? CarbonImmutable::instance(Date::now());
            $this->window($from, $new->validUntil);
            $code = Codes::next($incident, 'IN', 'indicators');
            $this->ensureFree($incident, $new->patternType, $pattern);
            try {
                // Savepoint, so losing the race to the partial unique index leaves the transaction usable.
                $indicator = DB::transaction(static fn (): Indicator => Indicator::query()->create([
                    'incident_id' => $incident->id,
                    'code' => $code,
                    'name' => $new->name,
                    'description' => $new->description,
                    'pattern_type' => $new->patternType,
                    'pattern' => $pattern,
                    'pattern_version' => $new->patternVersion ?? $new->patternType->defaultVersion(),
                    'valid_from' => $from,
                    'valid_until' => $new->validUntil,
                    'indicator_types' => array_map(static fn (IndicatorType $t): string => $t->value, $new->indicatorTypes),
                    'kill_chain_phases' => array_map(static fn (Tactic $t): string => $t->value, $new->killChainPhases),
                    'review_state' => ReviewState::initialFor($author),
                    'confidence' => $new->confidence,
                    'author_id' => $author->id,
                ]));
            } catch (UniqueConstraintViolationException $e) {
                $this->ensureFree($incident, $new->patternType, $pattern);

                throw new CodedConflict('Another Indicator already holds this pattern.', [], $e);
            }
            $this->syncLinks($incident, $indicator, $new->links, $author);
            foreach ($new->citations as $i => $citation) {
                $this->citations->add($incident, ClaimType::Indicator, $indicator->id, $citation, $author, "citations.{$i}.evidence");
            }

            return $indicator;
        });
    }

    /**
     * `pattern` and `pattern_type` are not among the columns: a new rule is a new Indicator.
     *
     * @param  array<string, mixed>  $columns  name, description, pattern_version, valid_from, valid_until, indicator_types, kill_chain_phases, confidence
     * @param  list<NewIndicatorLink>|null  $links  replaces the links when given
     *
     * @throws StaleRecord
     * @throws ValidationException
     */
    public function edit(Indicator $indicator, int $version, array $columns, ?array $links, Principal $author): Indicator
    {
        $incident = Incident::query()->findOrFail($indicator->incident_id);

        return DB::transaction(function () use ($incident, $indicator, $version, $columns, $links, $author): Indicator {
            $stored = Indicator::query()->whereKey($indicator->id)->lockForUpdate()->firstOrFail();
            if ($stored->version !== $version) {
                throw new StaleRecord($stored);
            }
            $from = array_key_exists('valid_from', $columns) ? $columns['valid_from'] : $stored->valid_from;
            $until = array_key_exists('valid_until', $columns) ? $columns['valid_until'] : $stored->valid_until;
            assert($from instanceof CarbonImmutable && ($until === null || $until instanceof CarbonImmutable));
            $this->window($from, $until);
            if ($links !== null && $this->syncLinks($incident, $stored, $links, $author)) {
                $columns['link_revision'] = $stored->link_revision + 1;
            }

            return $stored->change($version, $columns, $author);
        });
    }

    /**
     * Removes the Indicator with its links and Citations; they stay in the audit log. Refused while a Finding cites it.
     *
     * @throws StaleRecord
     * @throws CodedConflict
     */
    public function delete(Indicator $indicator, int $version, Principal $author): void
    {
        DB::transaction(function () use ($indicator, $version, $author): void {
            $indicator->tombstone($version, $author);

            $citing = FindingCitation::query()->with('finding')->where('target_type', CitationTarget::Indicator)->where('target_id', $indicator->id)->get()
                ->map(static fn (FindingCitation $l): string => $l->finding->code)->unique()->sort()->values()->all();
            if ($citing !== []) {
                throw new CodedConflict('Cited by '.implode(', ', $citing).'; remove those Citations first.', array_values($citing));
            }
            $owned = [
                ...IndicatorLink::query()->where('indicator_id', $indicator->id)->get()->all(),
                ...Citation::query()->on(ClaimType::Indicator, $indicator->id)->get()->all(),
            ];
            array_map(static fn (Record $r): Record => $r->tombstone($r->version, $author), $owned);
        });
    }

    /** @throws ValidationException */
    public function cite(Incident $incident, Indicator $indicator, NewCitation $cite, Principal $author): Citation
    {
        return $this->citations->add($incident, ClaimType::Indicator, $indicator->id, $cite, $author);
    }

    /** @throws ValidationException */
    private function window(CarbonImmutable $from, ?CarbonImmutable $until): void
    {
        if ($until !== null && ! $until->gt($from)) {
            throw ValidationException::withMessages(['valid_until' => ['valid_until must be after valid_from.']]);
        }
    }

    /** @throws CodedConflict */
    private function ensureFree(Incident $incident, PatternType $type, string $pattern): void
    {
        $held = Indicator::query()->where('incident_id', $incident->id)->where('pattern_type', $type)->whereRaw('md5(pattern) = md5(?)', [$pattern])->value('code');
        if (is_string($held)) {
            throw new CodedConflict("{$held} already holds this pattern.", [$held]);
        }
    }

    /**
     * Makes the live links equal `$wanted`: ones dropped are tombstoned, new ones created.
     *
     * @param  list<NewIndicatorLink>  $wanted
     * @return bool whether any link was added or dropped
     *
     * @throws ValidationException
     */
    private function syncLinks(Incident $incident, Indicator $indicator, array $wanted, Principal $author): bool
    {
        $resolved = [];
        foreach ($wanted as $i => $link) {
            [$column, $id] = $this->resolve($incident, $link, "links.{$i}.code");
            $resolved["{$link->relation->value}:{$column}:{$id}"] = [$link->relation, $column, $id];
        }
        $have = [];
        $changed = false;
        foreach (IndicatorLink::query()->where('indicator_id', $indicator->id)->get() as $row) {
            $column = $row->observation_id !== null ? 'observation_id' : 'reference_id';
            $key = "{$row->relation->value}:{$column}:".($row->observation_id ?? $row->reference_id);
            if (isset($resolved[$key])) {
                $have[$key] = true;

                continue;
            }
            $row->tombstone($row->version, $author);
            $changed = true;
        }
        foreach ($resolved as $key => [$relation, $column, $id]) {
            if (isset($have[$key])) {
                continue;
            }
            IndicatorLink::query()->create([
                'incident_id' => $incident->id,
                'indicator_id' => $indicator->id,
                'relation' => $relation,
                $column => $id,
                'author_id' => $author->id,
            ]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @return array{string, string} the column to fill and the id: an Observation of the Incident, else a Reference Data item
     *
     * @throws ValidationException
     */
    private function resolve(Incident $incident, NewIndicatorLink $link, string $field): array
    {
        $fail = static fn (string $message): ValidationException => ValidationException::withMessages([$field => [$message]]);
        $prefixes = array_map(static fn (Kind $k): string => $k->prefix(), Kind::cases());
        $isObservation = preg_match('/^([A-Z]{2})-\d+$/', $link->code, $m) === 1 && in_array($m[1], $prefixes, true);

        if ($isObservation) {
            $observation = Observation::query()->live()->where('incident_id', $incident->id)->where('code', $link->code)->first()
                ?? throw $fail("{$link->code} is not an Observation in this Incident.");
            $kinds = $link->relation->observationKinds();
            if ($kinds !== null && ! in_array($observation->kind, $kinds, true)) {
                throw $fail("An Indicator cannot {$link->relation->value} {$link->code} ({$observation->kind->value}).");
            }

            return ['observation_id', $observation->id];
        }

        try {
            $item = $this->items->find($link->code);
        } catch (NotFoundHttpException) {
            throw $fail("{$link->code} is not in Reference Data.");
        }
        if (! in_array($item->kind, $link->relation->referenceKinds(), true)) {
            throw $fail("An Indicator cannot {$link->relation->value} {$link->code} ({$item->kind->value}).");
        }

        return ['reference_id', $item->id];
    }
}
