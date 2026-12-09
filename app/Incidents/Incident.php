<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use App\Records\Record;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A matter under investigation; sub-incidents nest to any depth. The parent is set at creation and never changes.
 *
 * @property string|null $parent_id
 * @property string $title
 * @property string|null $summary
 * @property CarbonImmutable|null $purged_at
 * @property-read Incident|null $parent
 */
final class Incident extends Record
{
    use HasDisplayReference;

    protected $table = 'incidents';

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Incident;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'purged_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Incident, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<RoleGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(RoleGrant::class);
    }

    /**
     * Incidents the Principal may see: every one for an Administrator, else those under a Role Grant (direct or inherited).
     *
     * @param  Builder<Incident>  $query
     */
    public function scopeVisibleTo(Builder $query, Principal $principal): void
    {
        if ($principal->is_admin) {
            return;
        }
        $query->whereRaw(<<<'SQL'
            incidents.id in (
                with recursive reach(id) as (
                    select incident_id from role_grants where principal_id = ? and deleted_at is null
                    union
                    select i.id from incidents i join reach r on i.parent_id = r.id where i.deleted_at is null
                )
                select id from reach
            )
            SQL, [$principal->id]);
    }

    /**
     * This Incident's id and its ancestors' ids, nearest first. A Role Grant on any of them applies here.
     *
     * @return list<string>
     */
    public function lineageIds(): array
    {
        /** @var list<object{id: string}> $rows */
        $rows = DB::select(<<<'SQL'
            with recursive lineage(id, parent_id, depth) as (
                select id, parent_id, 0 from incidents where id = ?
                union all
                select i.id, i.parent_id, l.depth + 1 from incidents i join lineage l on i.id = l.parent_id
            )
            select id from lineage order by depth
            SQL, [$this->id]);

        return array_map(static fn (object $row): string => $row->id, $rows);
    }

    /**
     * This Incident's id and the ids of all its sub-incidents, at any depth.
     *
     * @return list<string>
     */
    public function treeIds(): array
    {
        /** @var list<object{id: string}> $rows */
        $rows = DB::select(<<<'SQL'
            with recursive tree(id) as (
                select id from incidents where id = ?
                union
                select i.id from incidents i join tree t on i.parent_id = t.id
            )
            select id from tree
            SQL, [$this->id]);

        return array_map(static fn (object $row): string => $row->id, $rows);
    }

    /**
     * The Incidents the principal may view, by reference.
     *
     * @return Builder<self>
     */
    public static function visibleList(Principal $principal): Builder
    {
        return self::query()->visibleTo($principal)->with('parent')->orderBy('reference_number');
    }

    /** Creates an Incident (top-level when `$parent` is null) authored by `$author`. */
    public static function open(?self $parent, string $title, ?string $summary, Principal $author): self
    {
        return self::query()->create(['parent_id' => $parent?->id, 'title' => $title, 'summary' => $summary, 'author_id' => $author->id]);
    }
}
