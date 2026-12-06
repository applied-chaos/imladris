<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Citations\ClaimType;
use App\Data\ReferenceLinkData;
use App\Data\ReferenceRelatedData;
use App\Models\Principal;
use App\Observations\ObservationPresenter;
use App\Records\Confidence;
use App\Records\Markings;
use App\Tags\Tags;
use App\Text\Markdown;
use Illuminate\Database\Eloquent\Collection;

final class ReferenceLinkPresenter
{
    public function __construct(private readonly ObservationPresenter $presenter, private readonly Tags $tags) {}

    /**
     * @param  list<ReferenceLink>  $links
     * @return list<ReferenceLinkData>
     */
    public function links(array $links, Principal $viewer): array
    {
        $items = (new Collection($links))->load(['author', 'reference']);
        $sources = ReferenceLinks::sources($links);
        $citations = $this->presenter->citations(ClaimType::ReferenceLink, array_map(static fn (ReferenceLink $l): string => $l->id, $links), $viewer);

        $marks = Markings::of($items);
        $tags = $this->tags->forRecords($items);

        return array_values($items->map(static fn (ReferenceLink $l): ReferenceLinkData => new ReferenceLinkData(
            $l->code,
            $l->type,
            $l->source_type,
            $sources[$l->id]['code'],
            $sources[$l->id]['name'],
            ReferenceRelatedData::fromItem($l->reference),
            $l->confidence,
            Confidence::label($l->confidence),
            $l->description,
            Markdown::toHtml($l->description),
            $l->review_state,
            $l->author->username,
            $l->created_at->toIso8601String(),
            $citations[$l->id] ?? [],
            $l->version,
            $marks[$l->id]->tlp,
            $marks[$l->id]->pap,
            $marks[$l->id]->tlpInherited,
            $marks[$l->id]->papInherited,
            $tags[$l->id] ?? [],
        ))->all());
    }
}
