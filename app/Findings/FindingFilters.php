<?php

declare(strict_types=1);

namespace App\Findings;

use App\Filters\Fields;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Observations\ObservationFilters;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Tags\TagFilters;
use App\Tags\Taggable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** No `category:` field: only Events and Observations carry a Category (ADR 0036). */
final class FindingFilters
{
    /** @param  Closure(SupportFilter): list<string>  $codesBySupport  codes the Support walk puts under a filter; asked only when `support:` is used */
    public static function registry(Closure $codesBySupport): FilterRegistry
    {
        $effective = static fn (string $own, string $default): string => "coalesce(findings.{$own}, (select incidents.{$default} from incidents where incidents.id = findings.incident_id))";

        return new FilterRegistry([
            Fields::enum('state', ReviewState::class, 'findings.review_state'),
            ObservationFilters::author('findings.author_id'),
            ObservationFilters::import('findings.id', 'findings.incident_id', null, 'finding'),
            Fields::ranked('tlp', Tlp::cases(), $effective('tlp', 'default_tlp')),
            Fields::ranked('pap', Pap::cases(), $effective('pap', 'default_pap')),
            Fields::date('created', 'findings.created_at'),
            Fields::date('updated', 'findings.updated_at'),
            Fields::integer('confidence', 'findings.confidence'),
            new FilterField(
                'support',
                static fn (string $v): ?SupportFilter => ($f = SupportFilter::tryFrom(strtolower($v))) === SupportFilter::All ? null : $f,
                static function (Builder $q, mixed $c, mixed $support) use ($codesBySupport): void {
                    assert($support instanceof SupportFilter);
                    $q->whereIn('findings.code', $codesBySupport($support));
                },
                values: ['supported', 'unsupported', 'refuted', 'cycle'],
            ),
            ...TagFilters::fields('findings.id', 'findings.incident_id', Taggable::Finding),
        ], ['findings.code', 'findings.statement']);
    }
}
