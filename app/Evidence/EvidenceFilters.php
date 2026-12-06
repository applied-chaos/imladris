<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Filters\Fields;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\Pap;
use App\Records\Tlp;
use App\Tags\TagFilters;
use App\Tags\Taggable;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The Evidence list's filter fields. Restricted items the reader is not named on show only code and hash, so title,
 * description, filename, tags, status, type and collector never match them (free text and those fields see nothing).
 * `restricted:` does match them: the stub already says the item is restricted.
 */
final class EvidenceFilters
{
    public static function registry(Principal $viewer): FilterRegistry
    {
        $hidden = self::hidden($viewer);
        $hiddenExpression = DB::raw("({$hidden})"); // @phpstan-ignore argument.type (fixed SQL and a validated uuid)
        $effective = static fn (string $own, string $default): string => "coalesce(evidence.{$own}, (select incidents.{$default} from incidents where incidents.id = evidence.incident_id))";
        $visible = static fn (string $column): string => "case when {$hidden} then null else evidence.{$column} end";

        return new FilterRegistry([
            self::visibleEnum('status', EvidenceStatus::class, 'evidence.status', $hidden),
            self::visibleEnum('type', EvidenceType::class, 'evidence.type', $hidden),
            self::collector($hidden),
            Fields::ranked('tlp', Tlp::cases(), $effective('tlp', 'default_tlp')),
            Fields::ranked('pap', Pap::cases(), $effective('pap', 'default_pap')),
            Fields::date('created', 'evidence.created_at'),
            Fields::date('updated', 'evidence.updated_at'),
            new FilterField(
                'restricted',
                static fn (string $v): ?bool => match (strtolower($v)) {
                    'yes', 'true' => true,
                    'no', 'false' => false,
                    default => null,
                },
                static function (Builder $q, mixed $c, mixed $wanted): void {
                    $named = DB::table('evidence_named_members')->whereColumn('evidence_named_members.evidence_id', 'evidence.id')->whereNull('evidence_named_members.deleted_at');
                    $wanted === true ? $q->whereExists($named) : $q->whereNotExists($named);
                },
            ),
            ...TagFilters::fields('evidence.id', 'evidence.incident_id', Taggable::Evidence, $hiddenExpression),
        ], ['evidence.code', 'evidence.sha256', $visible('title'), $visible('description'), $visible('filename')]);
    }

    /**
     * SQL true for Restricted items that do not name the viewer; the id is a uuid, so it is inlined rather than bound.
     */
    private static function hidden(Principal $viewer): string
    {
        assert(Str::isUuid($viewer->id));

        $sql = '(exists (select 1 from evidence_named_members n where n.evidence_id = evidence.id and n.deleted_at is null)'
            ." and not exists (select 1 from evidence_named_members n where n.evidence_id = evidence.id and n.deleted_at is null and n.principal_id = '{$viewer->id}'))";

        return $sql;
    }

    /** @param  class-string<BackedEnum>  $enum */
    private static function visibleEnum(string $name, string $enum, string $column, string $hidden): FilterField
    {
        return new FilterField(
            $name,
            static fn (string $v): ?BackedEnum => $enum::tryFrom(strtolower($v)),
            static function (Builder $q, mixed $c, mixed $value) use ($column, $hidden): void {
                assert($value instanceof BackedEnum);
                /** @var literal-string $guard fixed SQL plus a validated uuid */
                $guard = "not {$hidden}";
                $q->where($column, $value->value)->whereRaw($guard);
            },
        );
    }

    private static function collector(string $hidden): FilterField
    {
        return new FilterField(
            'author',
            static fn (string $v): string => strtolower($v),
            static function (Builder $q, mixed $c, mixed $name) use ($hidden): void {
                /** @var literal-string $guard fixed SQL plus a validated uuid */
                $guard = "not {$hidden}";
                $q->whereRaw($guard)->whereIn('evidence.collected_by', Principal::query()->select('id')->when(
                    $name === 'agent',
                    static fn (Builder $p) => $p->where('kind', PrincipalKind::Agent),
                    static fn (Builder $p) => $p->whereRaw('lower(username) = ?', [$name]),
                ));
            },
        );
    }
}
