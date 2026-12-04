<?php

declare(strict_types=1);

namespace App\Imports;

use App\Records\ReviewState;
use Illuminate\Support\Collection;

/** Reading what Imports did: their ledger rows with each record's current Review State, text and tombstone. */
final class ImportLedger
{
    public function __construct(private readonly RecordHandlers $handlers) {}

    /**
     * @param  list<string>  $importIds
     * @return Collection<int, ImportRecord>
     */
    public function rows(array $importIds): Collection
    {
        return ImportRecord::query()->whereIn('import_id', $importIds)->orderBy('position')->get();
    }

    /**
     * Review State of each record, by record id.
     *
     * @param  Collection<int, ImportRecord>  $rows
     * @return array<string, ReviewState>
     */
    public function states(Collection $rows): array
    {
        $out = [];
        foreach ($this->byType($rows) as $type => $ids) {
            $model = $this->handlers->for(RecordType::from($type))->model();
            foreach ($model::withTrashed()->whereIn('id', $ids)->get() as $record) {
                $state = $record->getAttribute('review_state');
                $out[$record->id] = $state instanceof ReviewState ? $state : ReviewState::from(is_string($state) ? $state : 'accepted');
            }
        }

        return $out;
    }

    /**
     * Ids of records that are tombstoned now.
     *
     * @param  Collection<int, ImportRecord>  $rows
     * @return array<string, true>
     */
    public function tombstoned(Collection $rows): array
    {
        $out = [];
        foreach ($this->byType($rows) as $type => $ids) {
            $model = $this->handlers->for(RecordType::from($type))->model();
            foreach ($model::onlyTrashed()->whereIn('id', $ids)->get() as $record) {
                $out[$record->id] = true;
            }
        }

        return $out;
    }

    /**
     * One line per record id.
     *
     * @param  Collection<int, ImportRecord>  $rows
     * @return array<string, string>
     */
    public function describe(Collection $rows): array
    {
        $out = [];
        foreach ($this->byType($rows) as $type => $ids) {
            $out += $this->handlers->for(RecordType::from($type))->describe($ids);
        }

        return $out;
    }

    /**
     * @param  Collection<int, ImportRecord>  $rows
     * @return array<string, list<string>>
     */
    private function byType(Collection $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[$row->record_type->value][] = $row->record_id;
        }

        return $out;
    }
}
