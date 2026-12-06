<?php

declare(strict_types=1);

namespace App\Observations;

use App\Citations\ClaimType;
use App\Data\VerdictData;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\Confidence;
use App\Records\Markings;
use App\Tags\Tags;
use Illuminate\Database\Eloquent\Collection;

final class VerdictPresenter
{
    public function __construct(private readonly ObservationPresenter $presenter, private readonly Tags $tags) {}

    /**
     * @param  list<Verdict>  $verdicts
     * @return list<VerdictData>
     */
    public function verdicts(array $verdicts, Principal $viewer): array
    {
        $items = (new Collection($verdicts))->load(['author', 'observation' => static fn ($q) => $q->withTrashed()]);
        $citations = $this->presenter->citations(ClaimType::Verdict, array_map(static fn (Verdict $v): string => $v->id, $verdicts), $viewer);

        $marks = Markings::of($items);
        $tags = $this->tags->forRecords($items);

        return array_values($items->map(static fn (Verdict $v): VerdictData => new VerdictData(
            $v->code,
            $v->observation->code,
            $v->observation->name,
            $v->verdict,
            $v->confidence,
            Confidence::label($v->confidence),
            $v->review_state,
            $v->author->username,
            $v->author->kind === PrincipalKind::Agent,
            $v->created_at->toIso8601String(),
            $citations[$v->id] ?? [],
            $v->version,
            $marks[$v->id]->tlp,
            $marks[$v->id]->pap,
            $marks[$v->id]->tlpInherited,
            $marks[$v->id]->papInherited,
            $tags[$v->id] ?? [],
        ))->all());
    }
}
