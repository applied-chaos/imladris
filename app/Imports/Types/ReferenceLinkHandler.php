<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\Outcome;
use App\Imports\RecordError;
use App\Imports\RecordType;
use App\Observations\Observations;
use App\Records\Record;
use App\ReferenceData\LinkSource;
use App\ReferenceData\LinkType;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\ReferenceItems;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinks;
use App\Timeline\Events;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Links from a Threat Actor Observation to Reference Data; Findings and Events become sources with their tickets (`LinkSource`). */
final class ReferenceLinkHandler extends RecordHandler
{
    public function __construct(
        private readonly ReferenceLinks $links,
        private readonly ReferenceItems $items,
        private readonly Observations $observations,
        private readonly Events $events,
    ) {}

    public function type(): RecordType
    {
        return RecordType::ReferenceLink;
    }

    public function model(): string
    {
        return ReferenceLink::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::ReferenceLink;
    }

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        $type = LinkType::from($record->string('link_type'));
        $source = $ctx->ref($record->string('source'), RecordType::Observation, RecordType::Event);
        $isEvent = str_starts_with($source, 'EVT-');
        $reference = $record->string('reference');
        $sourceId = $isEvent ? $this->events->find($ctx->incident, $source)->id : $this->observations->find($ctx->incident, $source)->id;
        try {
            $item = $this->items->find($reference);
        } catch (NotFoundHttpException) {
            throw new RecordError("{$reference} is not in Reference Data");
        }

        $existing = ReferenceLink::query()->where('incident_id', $ctx->incident->id)->where('type', $type)
            ->where('source_type', $isEvent ? LinkSource::Event : LinkSource::Observation)->where('source_id', $sourceId)->where('reference_id', $item->id)->first();
        if ($existing !== null) {
            return $this->matched($existing, $existing->code, $record, $ctx);
        }

        $created = $this->links->record(
            $ctx->incident,
            $type,
            $source,
            $reference,
            $record->optionalInt('confidence'),
            $record->string('description'),
            $this->citations($record),
            $ctx->author,
        );
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof ReferenceLink);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    public function describe(array $ids): array
    {
        $out = [];
        foreach (ReferenceLink::withTrashed()->whereIn('id', $ids)->get() as $link) {
            $name = ReferenceItem::query()->whereKey($link->reference_id)->value('name');
            $out[$link->id] = "{$link->type->value} ".(is_string($name) ? $name : '');
        }

        return $out;
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return array_values(Citation::withTrashed()->on(ClaimType::ReferenceLink, $record->id)->get()->all());
    }

    public function needs(Record $record): array
    {
        assert($record instanceof ReferenceLink);

        return $record->source_type === LinkSource::Observation ? [$record->source_id] : [];
    }
}
