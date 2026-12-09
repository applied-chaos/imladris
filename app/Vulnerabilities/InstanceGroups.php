<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

use Illuminate\Support\Facades\DB;

/**
 * Instances are insert-only, so merging two Entities that each had an Instance of one Vulnerability leaves two rows. They are one
 * Instance to every reader: the oldest row stands for the group, and the others' links and State Assertions count for it.
 */
final class InstanceGroups
{
    /** The Entity an Instance row (`$alias`) means today: the one its Entity was merged into, if any. */
    public const string CANONICAL_ENTITY = 'coalesce((select merged_into from entities where entities.id = vulnerability_instances.entity_id), vulnerability_instances.entity_id)';

    public const string OLDER_CANONICAL_ENTITY = 'coalesce((select merged_into from entities where entities.id = older.entity_id), older.entity_id)';

    public const string MEMBER_CANONICAL_ENTITY = 'coalesce((select merged_into from entities where entities.id = member.entity_id), member.entity_id)';

    /**
     * Every Instance that is not the oldest of its group, by id, with the id of the one that stands for it.
     *
     * @return array<string, string>
     */
    public static function standIns(): array
    {
        /** @var list<object{id: mixed, stands_for: mixed}> $rows */
        $rows = DB::select(<<<'SQL'
            select id, stands_for from (
                select id, first_value(id) over (
                    partition by vulnerability_id, coalesce((select merged_into from entities where entities.id = vulnerability_instances.entity_id), entity_id)
                    order by created_at, reference_number
                ) as stands_for
                from vulnerability_instances
            ) grouped where id <> stands_for
            SQL);

        $map = [];
        foreach ($rows as $row) {
            if (is_string($row->id) && is_string($row->stands_for)) {
                $map[$row->id] = $row->stands_for;
            }
        }

        return $map;
    }
}
