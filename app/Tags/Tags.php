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
    /** @return list<TagData> every Tag a record of the Incident may take, system-wide and local, by name */
    public function available(Incident $incident): array
    {
        $tags = Tag::query()->where(static fn ($q) => $q->whereNull('incident_id')->orWhere('incident_id', $incident->id))
            ->orderBy('name')->orderBy('incident_id')->get();

        return array_values($tags->map(TagData::fromTag(...))->all());
    }

    /**
     * A name held by a system-wide Tag wins over a new local one.
     *
     * @return list<TagData> the record's Tags afterwards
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

    /**
     * Takes the named Tag off the record; a Tag that is not on it is a no-op.
     *
     * @return list<TagData> the record's Tags afterwards
     */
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
     * Two queries however many records, for the Data objects that carry Tags.
     *
     * @param  iterable<Record>  $records
     * @return array<string, list<TagData>> by record id; records with no Tag are absent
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

    private static function refuseVerdictName(string $name): void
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
