<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Evidence\Evidence;
use App\Findings\Finding;
use App\Findings\FindingLink;
use App\Findings\Findings;
use App\Findings\LinkTarget;
use App\Findings\NewFindingCitation;
use App\Findings\Support\NodeKind;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Records\Record;

final class FindingHandler extends RecordHandler
{
    public function __construct(private readonly Findings $findings) {}

    public function type(): RecordType
    {
        return RecordType::Finding;
    }

    public function model(): string
    {
        return Finding::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::Finding;
    }

    public function supportNode(): NodeKind
    {
        return NodeKind::Finding;
    }

    public function apply(array $record, ApplyContext $ctx): Applied
    {
        $statement = (string) $record['statement'];
        $existing = Finding::query()->where('incident_id', $ctx->incident->id)
            ->whereRaw("lower(regexp_replace(trim(statement), '\\s+', ' ', 'g')) = ?", [$this->key($statement)])->first();
        if ($existing !== null) {
            return new Applied($existing, $existing->code, Outcome::Matched);
        }

        $created = $this->findings->record(
            $ctx->incident,
            $statement,
            is_string($record['narrative'] ?? null) ? $record['narrative'] : '',
            is_int($record['confidence'] ?? null) ? $record['confidence'] : null,
            [],
            $ctx->author,
        );
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Finding);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    /** Findings cite Relationships, Verdicts, Reference Links and each other, so their Citations go in once all of those exist. */
    public function settleLinks(array $record, ApplyContext $ctx): void
    {
        $resolved = $ctx->resolved((string) $record['id']);
        $entry = $ctx->entry((string) $record['id']);
        if ($resolved === null || $entry === null) {
            return;
        }
        $finding = Finding::query()->findOrFail($resolved->id);
        $matched = $entry->outcome === Outcome::Matched;
        $have = $matched ? $this->cited($finding) : [];
        $cites = $record['citations'] ?? [];
        assert(is_array($cites));
        $added = [];
        foreach ($cites as $input) {
            assert(is_array($input));
            $target = $ctx->ref((string) $input['target'], RecordType::Relationship, RecordType::Verdict, RecordType::ReferenceLink, RecordType::Finding);
            $cite = NewFindingCitation::fromInput([...$input, 'target' => $target]);
            $key = $this->citationKey($cite, $ctx);
            if (in_array($key, $have, true)) {
                continue;
            }
            $id = $this->findings->cite($ctx->incident, $finding, $cite, $ctx->author);
            if ($matched) {
                $added[] = $id;
                $have[] = $key;
            }
        }
        if ($added !== []) {
            $entry->forceFill(['added' => [...$entry->added, ...$added]])->save();
        }
    }

    public function describe(array $ids): array
    {
        return array_map(strval(...), Finding::withTrashed()->whereIn('id', $ids)->pluck('statement', 'id')->all());
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return [
            ...Citation::withTrashed()->on(ClaimType::Finding, $record->getKey())->get()->all(),
            ...FindingLink::withTrashed()->where('finding_id', $record->getKey())->get()->all(),
        ];
    }

    private function key(string $statement): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $statement) ?? $statement));
    }

    /** A Citation as a Finding's own are compared: target code, stance, locator, excerpt. A record target is cited once, so only its code counts. */
    private function citationKey(NewFindingCitation $cite, ApplyContext $ctx): string
    {
        if ($cite->linkTarget() !== null) {
            return $cite->target;
        }
        $code = $cite->sha256 === null ? $cite->target : Evidence::query()->where('incident_id', $ctx->incident->id)->where('sha256', $cite->sha256)
            ->orderByRaw('code = ? desc', [$cite->target])->orderBy('code')->value('code');

        return implode('|', [is_string($code) ? $code : $cite->target, $cite->stance->value, $cite->locator, $cite->excerpt]);
    }

    /** @return list<string> */
    private function cited(Finding $finding): array
    {
        $keys = [];
        foreach (Citation::query()->on(ClaimType::Finding, $finding->id)->with('evidence')->get() as $c) {
            $keys[] = implode('|', [$c->evidence->code, $c->stance->value, $c->locator, $c->excerpt]);
        }
        foreach (FindingLink::query()->where('finding_id', $finding->id)->get() as $link) {
            $class = match ($link->target_type) {
                LinkTarget::Relationship => \App\Observations\Relationship::class,
                LinkTarget::Finding => Finding::class,
                LinkTarget::Verdict => \App\Observations\Verdict::class,
                LinkTarget::ReferenceLink => \App\ReferenceData\ReferenceLink::class,
            };
            $code = $class::query()->whereKey($link->target_id)->value('code');
            if (is_string($code)) {
                $keys[] = $code;
            }
        }

        return $keys;
    }
}
