<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Data\ObservationHistoryData;
use App\Models\Principal;
use App\Observations\History;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EventHistory
{
    public function __construct(private readonly History $history) {}

    public function for(Event $event, Principal $viewer, int $limit, ?int $cursor): ObservationHistoryData
    {
        $links = $this->ever('event_links', 'event_id', $event);
        $claims = $this->ever('reference_links', 'source_id', $event);
        $cited = '{'.implode(',', [$event->id, ...$claims]).'}';

        $scope = DB::table('audit_log')->where('audit_log.incident_id', $event->incident_id)->where(static function (Builder $q) use ($event, $links, $claims, $cited): void {
            $q->where(static fn (Builder $w) => $w->where('audit_log.entity_type', 'events')->where('audit_log.entity_id', $event->id))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'event_links')->whereIn('audit_log.entity_id', $links))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'reference_links')->whereIn('audit_log.entity_id', $claims))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'citations')
                    ->where(static fn (Builder $c) => $c->whereRaw("audit_log.after->>'claim_id' = any(?)", [$cited])
                        ->orWhereRaw("audit_log.before->>'claim_id' = any(?)", [$cited])));
        });

        return $this->history->page($scope, $viewer, $limit, $cursor);
    }

    /**
     * Ids of the rows of a table that were ever attached to the Event, withdrawn ones included.
     *
     * @return list<string>
     */
    private function ever(string $table, string $column, Event $event): array
    {
        $ids = [];
        foreach (DB::table('audit_log')->where('incident_id', $event->incident_id)->where('entity_type', $table)
            ->where(static fn (Builder $q) => $q->whereRaw('after->>? = ?', [$column, $event->id])->orWhereRaw('before->>? = ?', [$column, $event->id]))
            ->distinct()->pluck('entity_id') as $id) {
            $ids[] = is_string($id) ? $id : '';
        }

        return $ids;
    }
}
