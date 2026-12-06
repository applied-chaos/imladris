<?php

declare(strict_types=1);

namespace App\Tags;

use App\Data\ManagedTagData;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\StaleRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Creating, renaming, recolouring and deleting Tags themselves (the use of a Tag on a record is `Tags`). */
final class TagCatalogue
{
    /** @return list<ManagedTagData> */
    public function system(): array
    {
        return $this->views(array_values(Tag::query()->whereNull('incident_id')->orderBy('name')->get()->all()));
    }

    /** @return list<ManagedTagData> system-wide and the Incident's local Tags, system first */
    public function forIncident(Incident $incident): array
    {
        return $this->views(array_values(Tag::query()->where(static fn ($q) => $q->whereNull('incident_id')->orWhere('incident_id', $incident->id))
            ->orderByRaw('incident_id is not null')->orderBy('name')->get()->all()));
    }

    public function view(Tag $tag): ManagedTagData
    {
        return ManagedTagData::fromTag($tag, TagUse::query()->where('tag_id', $tag->id)->count());
    }

    /** The Tag a name means in the Incident: the system one, else the local one. */
    public function find(Incident $incident, string $name): ManagedTagData
    {
        return $this->view(Tag::query()->whereNull('incident_id')->where('name', $name)->first()
            ?? Tag::query()->where('incident_id', $incident->id)->where('name', $name)->firstOrFail());
    }

    public function createSystem(string $name, ?TagColour $colour, bool $exportable, Principal $author): ManagedTagData
    {
        return $this->guarded($name, fn (): Tag => Tag::query()->create([
            'incident_id' => null, 'name' => $name, 'color' => $colour, 'exportable' => $exportable, 'author_id' => $author->id,
        ]), null);
    }

    /**
     * @param  array<string, mixed>  $changes
     *
     * @throws StaleRecord
     */
    public function updateSystem(string $name, int $version, array $changes, Principal $author): ManagedTagData
    {
        $tag = Tag::query()->whereNull('incident_id')->where('name', $name)->firstOrFail();
        $new = $changes['name'] ?? $name;
        if ($tag->id === Tag::KEY_ID && $new !== $name) {
            throw ValidationException::withMessages(['name' => ['The built-in "key" Tag cannot be renamed.']]);
        }

        return $this->guarded(is_string($new) ? $new : $name, fn (): Tag => $tag->change($version, $changes, $author), null, $name);
    }

    public function createLocal(Incident $incident, string $name, ?TagColour $colour, Principal $author): ManagedTagData
    {
        return $this->guarded($name, fn (): Tag => Tag::query()->create([
            'incident_id' => $incident->id, 'name' => $name, 'color' => $colour, 'exportable' => false, 'author_id' => $author->id,
        ]), $incident);
    }

    /**
     * @param  array<string, mixed>  $changes
     *
     * @throws StaleRecord
     */
    public function updateLocal(Incident $incident, string $name, int $version, array $changes, Principal $author): ManagedTagData
    {
        $tag = $this->local($incident, $name);
        $new = $changes['name'] ?? $name;

        return $this->guarded(is_string($new) ? $new : $name, fn (): Tag => $tag->change($version, $changes, $author), $incident, $name);
    }

    /**
     * Tombstones the Tag and every live use of it together; the tagged records are not touched.
     *
     * @return int how many uses went
     *
     * @throws StaleRecord
     */
    public function deleteLocal(Incident $incident, string $name, int $version, Principal $author): int
    {
        $tag = $this->local($incident, $name);

        return DB::transaction(function () use ($tag, $version, $author): int {
            $tag->tombstone($version, $author);
            $uses = TagUse::query()->where('tag_id', $tag->id)->lockForUpdate()->get();
            $codes = $this->codes(array_values($uses->all()));
            foreach ($uses as $use) {
                $use->recordCode = $codes[$use->taggable_type->value][$use->taggable_id] ?? null;
                $use->tombstone($use->version, $author);
            }

            return $uses->count();
        });
    }

    private function local(Incident $incident, string $name): Tag
    {
        $system = Tag::query()->whereNull('incident_id')->where('name', $name)->exists();
        if ($system) {
            throw new AccessDeniedHttpException('This Tag is managed by an Admin.');
        }

        return Tag::query()->where('incident_id', $incident->id)->where('name', $name)->firstOrFail();
    }

    /**
     * Runs the write under a per-name lock after checking the name is free in its scope; the unique indexes
     * still decide a race the lock does not see.
     *
     * @param  callable(): Tag  $write
     */
    private function guarded(string $name, callable $write, ?Incident $incident, ?string $current = null): ManagedTagData
    {
        try {
            return DB::transaction(function () use ($name, $write, $incident, $current): ManagedTagData {
                if ($name !== $current) {
                    DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["tagname:{$name}"]);
                    Tags::refuseVerdictName($name);
                    $this->ensureFree($name, $incident);
                }

                return $this->view($write());
            });
        } catch (UniqueConstraintViolationException) {
            throw self::taken($name);
        }
    }

    private function ensureFree(string $name, ?Incident $incident): void
    {
        $query = Tag::query()->where('name', $name);
        if ($incident === null) {
            $clash = $query->exists();
        } else {
            $clash = $query->where(static fn ($q) => $q->whereNull('incident_id')->orWhere('incident_id', $incident->id))->exists();
        }
        if ($clash) {
            throw self::taken($name);
        }
    }

    private static function taken(string $name): ValidationException
    {
        return ValidationException::withMessages(['name' => ["A Tag named \"{$name}\" already exists."]]);
    }

    /**
     * @param  list<Tag>  $tags
     * @return list<ManagedTagData>
     */
    private function views(array $tags): array
    {
        $counts = TagUse::query()->whereIn('tag_id', array_map(static fn (Tag $t): string => $t->id, $tags))
            ->selectRaw('tag_id, count(*) as n')->groupBy('tag_id')->pluck('n', 'tag_id');

        return array_map(static fn (Tag $t): ManagedTagData => ManagedTagData::fromTag($t, is_numeric($n = $counts[$t->id] ?? 0) ? (int) $n : 0), $tags);
    }

    /**
     * @param  list<TagUse>  $uses
     * @return array<string, array<string, string|null>> code by tagged record id, per Taggable type
     */
    private function codes(array $uses): array
    {
        $ids = [];
        foreach ($uses as $use) {
            $ids[$use->taggable_type->value][] = $use->taggable_id;
        }
        $codes = [];
        foreach ($ids as $type => $list) {
            $model = Taggable::from($type)->model();
            foreach ($model::withTrashed()->whereIn('id', $list)->get() as $record) {
                $code = $record->getAttribute('code');
                $codes[$type][$record->id] = is_string($code) ? $code : null;
            }
        }

        return $codes;
    }
}
