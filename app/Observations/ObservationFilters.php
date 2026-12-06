<?php

declare(strict_types=1);

namespace App\Observations;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Filters\Fields;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ObservationFilters
{
    private static ?FilterRegistry $registry = null;

    public static function registry(): FilterRegistry
    {
        return self::$registry ??= new FilterRegistry([
            Fields::enum('state', ReviewState::class, 'observations.review_state'),
            self::author(),
            self::import(),
            Fields::ranked('tlp', Tlp::cases(), self::effective('tlp', 'default_tlp')),
            Fields::ranked('pap', Pap::cases(), self::effective('pap', 'default_pap')),
            Fields::date('created', 'observations.created_at'),
            Fields::date('updated', 'observations.updated_at'),
            self::cited(),
            ...SpecificFilters::all(),
        ], ['observations.code', 'observations.name', 'observations.natural_key']);
    }

    /** True unless the filter has a `merged` term; then that term decides which Merge tombstones show. */
    public static function hidesMerged(string $filter): bool
    {
        return SpecificFilters::hidesMerged($filter);
    }

    private static function effective(string $own, string $default): string
    {
        return "coalesce(observations.{$own}, (select incidents.{$default} from incidents where incidents.id = observations.incident_id))";
    }

    private static function author(): FilterField
    {
        return new FilterField(
            'author',
            static fn (string $v): string => strtolower($v),
            static function (Builder $q, mixed $c, mixed $name): void {
                $q->whereIn('observations.author_id', Principal::query()->select('id')->when(
                    $name === 'agent',
                    static fn (Builder $p) => $p->where('kind', PrincipalKind::Agent),
                    static fn (Builder $p) => $p->whereRaw('lower(username) = ?', [$name]),
                ));
            },
        );
    }

    private static function import(): FilterField
    {
        return new FilterField(
            'import',
            static fn (string $v): ?string => preg_match('/^IM-\d+$/i', $v) === 1 ? strtoupper($v) : null,
            static function (Builder $q, mixed $c, mixed $code): void {
                $q->whereIn('observations.id', DB::table('import_records')
                    ->join('imports', 'imports.id', '=', 'import_records.import_id')
                    ->whereColumn('imports.incident_id', 'observations.incident_id')
                    ->where('imports.code', $code)
                    ->where('import_records.record_type', 'observation')
                    ->where('import_records.outcome', 'created')
                    ->select('import_records.record_id'));
            },
        );
    }

    private static function cited(): FilterField
    {
        return new FilterField(
            'cited',
            static fn (string $v): ?bool => match (strtolower($v)) {
                'yes', 'true' => true,
                'no', 'false' => false,
                default => null,
            },
            static function (Builder $q, mixed $c, mixed $wanted): void {
                $citations = Citation::query()->where('claim_type', ClaimType::Observation)->select('claim_id');
                $wanted === true ? $q->whereIn('observations.id', $citations) : $q->whereNotIn('observations.id', $citations);
            },
        );
    }
}
