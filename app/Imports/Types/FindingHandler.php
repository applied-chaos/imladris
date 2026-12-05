<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Actions\CourseOfAction;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Evidence\Evidence;
use App\Findings\CitationTarget;
use App\Findings\Finding;
use App\Findings\FindingCitation;
use App\Findings\Findings;
use App\Findings\NewFindingCitation;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Indicators\Indicator;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Record;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;
use App\Timeline\Event;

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

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        $statement = $record->string('statement');
        $existing = Finding::query()->where('incident_id', $ctx->incident->id)
            ->whereRaw("lower(regexp_replace(trim(statement), '\\s+', ' ', 'g')) = ?", [$this->key($statement)])->first();
        if ($existing !== null) {
            return new Applied($existing, $existing->code, Outcome::Matched);
        }

        $created = $this->findings->record(
            $ctx->incident,
            $statement,
            $record->string('narrative'),
            $record->optionalInt('confidence'),
            [],
            $ctx->author,
        );
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof Finding);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    /** Findings cite Relationships, Verdicts, Reference Links and each other, so their Citations go in once all of those exist. */
    public function settleLinks(BundleRecord $record, ApplyContext $ctx): void
    {
        $resolved = $ctx->resolved($record->id());
        $entry = $ctx->entry($record->id());
        if ($resolved === null || $entry === null) {
            return;
        }
        $finding = Finding::query()->findOrFail($resolved->id);
        $matched = $entry->outcome === Outcome::Matched;
        $have = $matched ? $this->cited($finding) : [];
        $added = [];
        foreach ($record->maps('citations') as $input) {
            $target = $ctx->ref(is_string($input['target'] ?? null) ? $input['target'] : '', RecordType::Relationship, RecordType::Verdict, RecordType::ReferenceLink, RecordType::Finding, RecordType::Event, RecordType::CourseOfAction, RecordType::Indicator);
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
        return $this->column(Finding::withTrashed()->whereIn('id', $ids)->pluck('statement', 'id')->all());
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        $links = ReferenceLink::withTrashed()->where('source_type', LinkSource::Finding)->where('source_id', $record->id)->get();

        return [
            ...Citation::withTrashed()->on(ClaimType::Finding, $record->id)->get()->all(),
            ...FindingCitation::withTrashed()->where('finding_id', $record->id)->get()->all(),
            ...$links->all(),
            ...($links->isEmpty() ? [] : Citation::withTrashed()->where('claim_type', ClaimType::ReferenceLink)->whereIn('claim_id', $links->pluck('id'))->get()->all()),
        ];
    }

    private function key(string $statement): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $statement) ?? $statement));
    }

    /** A Citation as a Finding's own are compared: target code, stance, locator, excerpt. A record target is cited once, so only its code counts. */
    private function citationKey(NewFindingCitation $cite, ApplyContext $ctx): string
    {
        if ($cite->citationTarget() !== null) {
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
        foreach (FindingCitation::query()->where('finding_id', $finding->id)->get() as $link) {
            $class = match ($link->target_type) {
                CitationTarget::Relationship => Relationship::class,
                CitationTarget::Finding => Finding::class,
                CitationTarget::Verdict => Verdict::class,
                CitationTarget::ReferenceLink => ReferenceLink::class,
                CitationTarget::Event => Event::class,
                CitationTarget::CourseOfAction => CourseOfAction::class,
                CitationTarget::Indicator => Indicator::class,
            };
            $code = $class::query()->whereKey($link->target_id)->value('code');
            if (is_string($code)) {
                $keys[] = $code;
            }
        }

        return $keys;
    }
}
