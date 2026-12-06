<?php

declare(strict_types=1);

namespace App\Tags;

use App\Data\TagData;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\VerdictValue;
use App\Records\Record;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class Tags
{
    /** @return list<TagData> */
    public function available(Incident $incident): array
    {
        $tags = Tag::query()->where(static fn ($q) => $q->whereNull('incident_id')->orWhere('incident_id', $incident->id))
            ->orderBy('name')->orderBy('incident_id')->get();

        return array_values($tags->map(TagData::fromTag(...))->all());
    }

    /**
     * A name held by a system-wide Tag wins over a new local one.
     *
     * @return list<TagData>
     *
     * @throws ValidationException
     */
    public function apply(Incident $incident, Record $record, string $name, ?TagColour $colour, Principal $author): array
    {
        self::requireOwned($incident, $record);
        self::refuseVerdictName($name);

        DB::transaction(function () use ($incident, $record, $name, $colour, $author): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["tag:{$incident->id}:{$name}"]);
            $tag = $this->resolve($incident, $name) ?? Tag::query()->create([
                'incident_id' => $incident->id, 'name' => $name, 'color' => $colour, 'author_id' => $author->id,
            ]);
            $type = Taggable::of($record);
            if (TagUse::query()->where('tag_id', $tag->id)->where('taggable_type', $type)->where('taggable_id', $record->id)->exists()) {
                return;
            }
            $use = new TagUse(['incident_id' => $incident->id, 'tag_id' => $tag->id, 'taggable_type' => $type, 'taggable_id' => $record->id, 'author_id' => $author->id]);
            $use->recordCode = self::codeOf($record);
            $use->save();
        });

        return $this->forRecords([$record])[$record->id] ?? [];
    }

    /** @return list<TagData> */
    public function remove(Incident $incident, Record $record, string $name, Principal $author): array
    {
        self::requireOwned($incident, $record);

        DB::transaction(function () use ($incident, $record, $name, $author): void {
            $tag = $this->resolve($incident, $name);
            $use = $tag === null ? null : TagUse::query()->where('tag_id', $tag->id)
                ->where('taggable_type', Taggable::of($record))->where('taggable_id', $record->id)->lockForUpdate()->first();
            if ($use !== null) {
                $use->recordCode = self::codeOf($record);
                $use->tombstone($use->version, $author);
            }
        });

        return $this->forRecords([$record])[$record->id] ?? [];
    }

    /**
     * @param  list<Record>  $records
     * @return int the records that gained the Tag
     *
     * @throws ValidationException
     */
    public function applyMany(Incident $incident, array $records, string $name, ?TagColour $colour, Principal $author): int
    {
        foreach ($records as $record) {
            self::requireOwned($incident, $record);
        }
        self::refuseVerdictName($name);

        return DB::transaction(function () use ($incident, $records, $name, $colour, $author): int {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["tag:{$incident->id}:{$name}"]);
            $tag = $this->resolve($incident, $name);
            $held = $tag === null ? [] : TagUse::query()->where('tag_id', $tag->id)->whereIn('taggable_id', array_map(static fn (Record $r): string => $r->id, $records))
                ->pluck('taggable_id')->all();
            $missing = array_values(array_filter($records, static fn (Record $r): bool => ! in_array($r->id, $held, true)));
            if ($missing === []) {
                return 0;
            }
            $tag ??= Tag::query()->create(['incident_id' => $incident->id, 'name' => $name, 'color' => $colour, 'author_id' => $author->id]);
            foreach ($missing as $record) {
                $use = new TagUse(['incident_id' => $incident->id, 'tag_id' => $tag->id, 'taggable_type' => Taggable::of($record), 'taggable_id' => $record->id, 'author_id' => $author->id]);
                $use->recordCode = self::codeOf($record);
                $use->save();
            }

            return count($missing);
        });
    }

    /**
     * @param  list<Record>  $records
     * @return int the records that lost the Tag
     */
    public function removeMany(Incident $incident, array $records, string $name, Principal $author): int
    {
        foreach ($records as $record) {
            self::requireOwned($incident, $record);
        }

        return DB::transaction(function () use ($incident, $records, $name, $author): int {
            $tag = $this->resolve($incident, $name);
            if ($tag === null) {
                return 0;
            }
            $byId = [];
            foreach ($records as $record) {
                $byId[$record->id] = $record;
            }
            $uses = TagUse::query()->where('tag_id', $tag->id)->whereIn('taggable_id', array_keys($byId))->lockForUpdate()->get();
            foreach ($uses as $use) {
                $use->recordCode = self::codeOf($byId[$use->taggable_id]);
                $use->tombstone($use->version, $author);
            }

            return $uses->count();
        });
    }

    /** @param list<TagData> $tags in Tag order */
    public static function highlight(array $tags): ?TagColour
    {
        foreach ($tags as $tag) {
            if ($tag->color !== null) {
                return $tag->color;
            }
        }

        return null;
    }

    /**
     * @param  iterable<Record>  $records
     * @return array<string, list<TagData>>
     */
    public function forRecords(iterable $records): array
    {
        $ids = [];
        foreach ($records as $record) {
            $ids[] = $record->id;
        }
        if ($ids === []) {
            return [];
        }

        $uses = TagUse::query()->with('tag')->whereIn('taggable_id', $ids)->get();
        $byRecord = [];
        foreach ($uses as $use) {
            if ($use->tag !== null) {
                $byRecord[$use->taggable_id][] = TagData::fromTag($use->tag);
            }
        }
        foreach ($byRecord as $id => $tags) {
            usort($tags, static fn (TagData $a, TagData $b): int => strcmp($a->name, $b->name));
            $byRecord[$id] = $tags;
        }

        return $byRecord;
    }

    private function resolve(Incident $incident, string $name): ?Tag
    {
        return Tag::query()->whereNull('incident_id')->where('name', $name)->first()
            ?? Tag::query()->where('incident_id', $incident->id)->where('name', $name)->first();
    }

    public static function refuseVerdictName(string $name): void
    {
        if (VerdictValue::tryFrom($name) !== null) {
            throw ValidationException::withMessages(['name' => ["\"{$name}\" is a Verdict value; record a Verdict instead of a Tag."]]);
        }
    }

    private static function requireOwned(Incident $incident, Record $record): void
    {
        if (($record->getAttribute('incident_id')) !== $incident->id) {
            throw new LogicException('The record belongs to another Incident.');
        }
    }

    private static function codeOf(Record $record): ?string
    {
        $code = $record->getAttribute('code');

        return is_string($code) ? $code : null;
    }
}
