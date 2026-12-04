<?php

declare(strict_types=1);

namespace App\Imports;

use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Evidence\Evidence;
use App\Records\Record;

/** Gives a record that already existed the bundle Citations it does not have yet, so a re-import never drops new Evidence. */
final class MatchedCitations
{
    public function __construct(private readonly Citations $citations) {}

    /**
     * @param  list<NewCitation>  $incoming
     * @return list<string> ids of the Citations added, which a rollback withdraws
     */
    public function add(ApplyContext $ctx, ClaimType $type, Record $existing, array $incoming): array
    {
        $have = [];
        foreach (Citation::query()->on($type, $existing->id)->get() as $citation) {
            $have[$this->key($citation->evidence_id, $citation->stance->value, $citation->locator, $citation->excerpt)] = true;
        }
        $added = [];
        foreach ($incoming as $index => $new) {
            $evidence = $this->evidenceId($ctx, $new);
            $key = $evidence === null ? null : $this->key($evidence, $new->stance->value, $new->locator, $new->excerpt);
            if ($key !== null && isset($have[$key])) {
                continue;
            }
            $added[] = $this->citations->add($ctx->incident, $type, $existing->id, $new, $ctx->author, "citations.{$index}.evidence")->id;
            if ($key !== null) {
                $have[$key] = true;
            }
        }

        return $added;
    }

    private function evidenceId(ApplyContext $ctx, NewCitation $new): ?string
    {
        $query = Evidence::query()->where('incident_id', $ctx->incident->id);
        $found = $new->sha256 === null
            ? $query->where('code', $new->evidence)->first()
            : $query->where('sha256', $new->sha256)->orderByRaw('code = ? desc', [$new->evidence])->orderBy('code')->first();

        return $found?->id;
    }

    private function key(string $evidenceId, string $stance, string $locator, string $excerpt): string
    {
        return implode('|', [$evidenceId, $stance, $locator, $excerpt]);
    }
}
