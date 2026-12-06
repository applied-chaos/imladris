<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Categories\Categories;
use App\Categories\Category;
use App\Categories\CategorySubject;
use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Citations\Stance;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Drafts;
use App\Observations\Observation;
use App\Observations\ObservationMerge;
use App\Observations\Observations;
use App\Observations\Relationship;
use App\Observations\RelationshipType;
use App\Records\Codes;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Recognising that two Observations are one thing (Glossary: Merge). The absorbed Observation stays as a tombstone, a
 * `duplicate-of` Relationship with Citations is recorded, and every MergeParticipant moves its records to the survivor.
 * What changed is stored on the `ObservationMerge`, so the whole Merge can be reversed.
 */
final class ObservationMerger
{
    /** Not an attribute of the kind, so it is compared and written beside them. */
    private const string CATEGORY = 'category';

    public function __construct(
        private readonly Drafts $drafts,
        private readonly Observations $observations,
        private readonly Citations $citations,
        private readonly Categories $categories,
    ) {}

    /** @return list<FieldComparison> */
    public function compare(Observation $survivor, Observation $absorbed): array
    {
        $mine = $survivor->facts();
        $theirs = $absorbed->facts();
        $rows = [];
        foreach ($survivor->kind->definition()->fields() as $field) {
            $s = self::value($mine[$field] ?? null);
            $a = self::value($theirs[$field] ?? null);
            if (self::empty($s) && self::empty($a)) {
                continue;
            }
            $state = match (true) {
                self::empty($a) => FieldState::SurvivorOnly,
                self::empty($s) => FieldState::AbsorbedOnly,
                $s === $a => FieldState::Identical,
                default => FieldState::Conflict,
            };
            $rows[] = new FieldComparison($field, $s, $a, $state);
        }
        $s = $this->categoryName($survivor);
        $a = $this->categoryName($absorbed);
        if ($s !== null || $a !== null) {
            $state = match (true) {
                $a === null => FieldState::SurvivorOnly,
                $s === null => FieldState::AbsorbedOnly,
                $s === $a => FieldState::Identical,
                default => FieldState::Conflict,
            };
            $rows[] = new FieldComparison(self::CATEGORY, $s, $a, $state);
        }

        return $rows;
    }

    /** @return array<string, Resolution> */
    public function keepSurvivor(Observation $survivor, Observation $absorbed): array
    {
        $keep = [];
        foreach ($this->compare($survivor, $absorbed) as $row) {
            if ($row->state === FieldState::Conflict) {
                $keep[$row->field] = Resolution::Survivor;
            }
        }

        return $keep;
    }

    /** @throws ValidationException */
    public function assertMergeable(Observation $survivor, Observation $absorbed): void
    {
        if ($survivor->kind !== $absorbed->kind || $survivor->id === $absorbed->id) {
            throw ValidationException::withMessages(['into' => ['Only two different Observations of the same kind can merge.']]);
        }
    }

    public function preview(Incident $incident, Observation $absorbed, Observation $survivor, Principal $author): MergePreview
    {
        $this->assertMergeable($survivor, $absorbed);
        $pair = new MergePair($incident, $absorbed, $survivor, $author, $this);
        $moves = [];
        $proposed = $absorbed->review_state === ReviewState::Proposed ? [['code' => $absorbed->code, 'author' => $absorbed->author]] : [];
        foreach (MergeParticipants::applicable($absorbed->kind) as $participant) {
            $moves[] = new MergeMove($participant->name(), $participant->label(), $participant->count($pair), $participant->collisions($pair));
            $proposed = [...$proposed, ...$participant->proposed($pair)];
        }

        return new MergePreview($this->compare($survivor, $absorbed), $moves, $proposed);
    }

    /**
     * @param  array<string, Resolution>  $resolutions
     * @param  list<NewCitation>  $citations  Evidence for the duplicate-of claim; at least one, all supporting
     *
     * @throws ValidationException
     * @throws ConflictHttpException
     * @throws StaleRecord when either Observation changed since the versions the caller read
     */
    public function merge(Incident $incident, Observation $absorbed, int $absorbedVersion, Observation $survivor, int $survivorVersion, array $resolutions, array $citations, Principal $author): ObservationMerge
    {
        if ($citations === []) {
            throw ValidationException::withMessages(['citations' => ['A Merge needs at least one Citation.']]);
        }
        foreach ($citations as $index => $citation) {
            if ($citation->stance !== Stance::Supports) {
                throw ValidationException::withMessages(["citations.{$index}.stance" => ['A duplicate-of Citation must support the claim.']]);
            }
        }

        return DB::transaction(function () use ($incident, $absorbed, $absorbedVersion, $survivor, $survivorVersion, $resolutions, $citations, $author): ObservationMerge {
            Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
            $absorbed = $this->live($absorbed);
            $survivor = $this->live($survivor);
            foreach ([[$absorbed, $absorbedVersion], [$survivor, $survivorVersion]] as [$stored, $expected]) {
                if ($stored->version !== $expected) {
                    throw new StaleRecord($stored);
                }
            }
            $this->assertMergeable($survivor, $absorbed);

            return $this->mergeInto($incident, $absorbed, $survivor, $resolutions, $citations, $author);
        });
    }

    /**
     * @param  array<string, Resolution>  $resolutions
     * @param  list<NewCitation>  $citations
     */
    public function mergeInto(Incident $incident, Observation $absorbed, Observation $survivor, array $resolutions, array $citations, Principal $author): ObservationMerge
    {
        [$facts, $changed] = $this->resolve($survivor, $absorbed, $resolutions);

        $absorbed = $absorbed->change($absorbed->version, ['merged_into_id' => $survivor->id], $author);
        if ($changed !== []) {
            $category = $facts[self::CATEGORY] ?? null;
            unset($facts[self::CATEGORY]);
            $draft = $this->drafts->make($incident, $survivor->kind, $facts);
            $this->observations->ensureKeyFree($incident, $survivor->kind, $draft->key, $survivor->id);
            $columns = $draft->columns();
            if (array_key_exists(self::CATEGORY, $changed)) {
                $columns['category_id'] = is_string($category) ? $this->categoryId($survivor, $category) : null;
            }
            $survivor = $survivor->change($survivor->version, $columns, $author);
        }

        $pair = new MergePair($incident, $absorbed, $survivor, $author, $this, $citations);
        $moved = [];
        foreach (MergeParticipants::applicable($absorbed->kind) as $participant) {
            $moved[$participant->name()] = $participant->move($pair);
        }

        $duplicate = Relationship::query()->create([
            'incident_id' => $incident->id,
            'code' => Codes::next($incident, 'RL', 'relationships'),
            'type' => RelationshipType::DuplicateOf->value,
            'source_id' => $absorbed->id,
            'target_id' => $survivor->id,
            'review_state' => ReviewState::initialFor($author),
            'author_id' => $author->id,
        ]);
        foreach ($citations as $index => $citation) {
            $this->citations->add($incident, ClaimType::Relationship, $duplicate->id, $citation, $author, "citations.{$index}.evidence");
        }

        return ObservationMerge::query()->create([
            'incident_id' => $incident->id,
            'survivor_id' => $survivor->id,
            'absorbed_id' => $absorbed->id,
            'duplicate_of_id' => $duplicate->id,
            'changed' => $changed,
            'moved' => $moved,
            'author_id' => $author->id,
        ]);
    }

    /** @throws ConflictHttpException */
    public function reverse(Incident $incident, ObservationMerge $merge, Principal $author): ObservationMerge
    {
        return DB::transaction(function () use ($incident, $merge, $author): ObservationMerge {
            Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
            $merge = ObservationMerge::query()->whereKey($merge->id)->lockForUpdate()->firstOrFail();
            if ($merge->reversed_at !== null) {
                throw new ConflictHttpException('This Merge has already been reversed.');
            }
            $survivor = Observation::query()->findOrFail($merge->survivor_id);
            $absorbed = Observation::query()->findOrFail($merge->absorbed_id);
            if ($survivor->merged_into_id !== null) {
                throw new ConflictHttpException('Reverse the later Merge of the surviving record first.');
            }

            $pair = new MergePair($incident, $absorbed, $survivor, $author, $this);
            foreach (array_reverse(MergeParticipants::applicable($absorbed->kind)) as $participant) {
                $stored = $merge->moved[$participant->name()] ?? null;
                if (is_array($stored)) {
                    $participant->restore($pair, $stored);
                }
            }

            $duplicate = Relationship::query()->findOrFail($merge->duplicate_of_id);
            Citation::query()->on(ClaimType::Relationship, $duplicate->id)->get()
                ->each(static fn (Citation $citation) => $citation->tombstone($citation->version, $author));
            $duplicate->tombstone($duplicate->version, $author);

            $survivor = $survivor->fresh() ?? $survivor;
            $facts = $survivor->facts();
            $reverted = $facts;
            $categoryChange = $merge->changed[self::CATEGORY] ?? null;
            foreach ($merge->changed as $field => $change) {
                if ($field !== self::CATEGORY && ($facts[$field] ?? null) === $change['to']) {
                    $reverted[$field] = $change['from'];
                }
            }
            $revertCategory = $categoryChange !== null && $this->categoryName($survivor) === $categoryChange['to'];
            if ($reverted !== $facts || $revertCategory) {
                $draft = $this->drafts->make($incident, $survivor->kind, $reverted);
                $this->observations->ensureKeyFree($incident, $survivor->kind, $draft->key, $survivor->id);
                $columns = $draft->columns();
                if ($revertCategory) {
                    $from = $categoryChange['from'];
                    $columns['category_id'] = is_string($from) ? $this->categoryId($survivor, $from) : null;
                }
                $survivor->change($survivor->version, $columns, $author);
            }

            $this->observations->ensureKeyFree($incident, $absorbed->kind, $absorbed->natural_key, $absorbed->id);
            $absorbed = $absorbed->fresh() ?? $absorbed;
            $absorbed->change($absorbed->version, ['merged_into_id' => null], $author);

            return $merge->change($merge->version, ['reversed_at' => Date::now(), 'reversed_by' => $author->id], $author);
        });
    }

    /** @throws NotFoundHttpException */
    public function reverseById(Incident $incident, string $id, Principal $author): ObservationMerge
    {
        $merge = ObservationMerge::query()->where('incident_id', $incident->id)->whereKey($id)->first()
            ?? throw new NotFoundHttpException('Merge not found');

        return $this->reverse($incident, $merge, $author);
    }

    /**
     * @param  array<string, Resolution>  $resolutions
     * @return array{0: array<string, mixed>, 1: array<string, array{from: mixed, to: mixed}>}
     *
     * @throws ValidationException
     */
    private function resolve(Observation $survivor, Observation $absorbed, array $resolutions): array
    {
        $rows = [];
        foreach ($this->compare($survivor, $absorbed) as $row) {
            $rows[$row->field] = $row;
        }
        $conflicts = array_keys(array_filter($rows, static fn (FieldComparison $row): bool => $row->state === FieldState::Conflict));

        $unknown = array_values(array_diff(array_keys($resolutions), $conflicts));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['resolutions' => ['Nothing to resolve for '.implode(', ', $unknown).'.']]);
        }
        $unresolved = array_values(array_diff($conflicts, array_keys($resolutions)));
        if ($unresolved !== []) {
            throw ValidationException::withMessages(['resolutions' => ['Choose which value to keep for '.implode(', ', $unresolved).'.']]);
        }

        $before = $survivor->facts();
        $before[self::CATEGORY] = $this->categoryName($survivor);
        $facts = $before;
        foreach ($rows as $field => $row) {
            $facts[$field] = match ($row->state) {
                FieldState::AbsorbedOnly => $row->absorbed,
                FieldState::Conflict => $this->choose($field, $row, $resolutions[$field]),
                FieldState::Identical, FieldState::SurvivorOnly => $facts[$field] ?? null,
            };
        }
        $changed = [];
        foreach ($facts as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changed[$field] = ['from' => $before[$field] ?? null, 'to' => $value];
            }
        }

        return [$facts, $changed];
    }

    /** @return string|int|list<string>|null */
    private function choose(string $field, FieldComparison $row, Resolution $choice): string|int|array|null
    {
        return match ($choice) {
            Resolution::Survivor => $row->survivor,
            Resolution::Absorbed => $row->absorbed,
            Resolution::Both => match (true) {
                $field === self::CATEGORY => throw ValidationException::withMessages(['resolutions' => ['category cannot keep both values.']]),
                is_string($row->survivor) && is_string($row->absorbed) => "{$row->survivor}; {$row->absorbed}",
                is_array($row->survivor) && is_array($row->absorbed) => array_values(array_unique([...$row->survivor, ...$row->absorbed])),
                default => throw ValidationException::withMessages(['resolutions' => ["{$field} cannot keep both values."]]),
            },
        };
    }

    private function categoryName(Observation $observation): ?string
    {
        $name = $observation->category_id === null ? null : Category::query()->whereKey($observation->category_id)->value('name');

        return is_string($name) ? $name : null;
    }

    /** The id of the named Category for this kind, retired or not: a Merge may carry over a value the list no longer offers. */
    private function categoryId(Observation $observation, string $name): string
    {
        $category = $this->categories->find(CategorySubject::Observation, $observation->kind->value, $name);

        return $category === null ? throw new \LogicException("Category {$name} is not in the list for {$observation->kind->value}.") : $category->id;
    }

    /** @throws ConflictHttpException */
    private function live(Observation $observation): Observation
    {
        $fresh = Observation::query()->whereKey($observation->id)->lockForUpdate()->firstOrFail();
        if ($fresh->merged_into_id !== null) {
            throw new ConflictHttpException("{$fresh->code} was already merged into another Observation.");
        }

        return $fresh;
    }

    /** @return string|int|list<string>|null */
    private static function value(mixed $value): string|int|array|null
    {
        return match (true) {
            is_string($value), is_int($value) => $value,
            is_array($value) => array_values(array_filter($value, is_string(...))),
            default => null,
        };
    }

    /** @param string|int|list<string>|null $value */
    private static function empty(string|int|array|null $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
