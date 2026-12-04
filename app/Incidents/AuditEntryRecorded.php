<?php

declare(strict_types=1);

namespace App\Incidents;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells an Incident's members that an audit entry exists. Never carries record content (ADR 0016). */
final class AuditEntryRecorded implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public string $broadcastQueue = 'broadcasts';

    public function __construct(
        public readonly string $incidentCode,
        public readonly string $recordType,
        public readonly ?string $code,
        public readonly string $action,
        public readonly int $sequence,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('incident.'.$this->incidentCode)];
    }

    public function broadcastAs(): string
    {
        return 'audit.recorded';
    }

    /** @return array{record_type: string, code: string|null, action: string, sequence: int} */
    public function broadcastWith(): array
    {
        return [
            'record_type' => $this->recordType,
            'code' => $this->code,
            'action' => $this->action,
            'sequence' => $this->sequence,
        ];
    }
}
