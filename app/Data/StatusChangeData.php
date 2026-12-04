<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\IncidentStatus;
use App\Incidents\StatusChangeText;
use App\Timeline\Event;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Incident Status change, read back from its status Event. `from` and `to` are null only if the Event text is not ours. */
#[TypeScript]
final class StatusChangeData extends Data
{
    public function __construct(
        public string $code,
        public ?IncidentStatus $from,
        public ?IncidentStatus $to,
        public string $reason,
        public string $at,
        public string $by,
    ) {}

    public static function fromEvent(Event $event): self
    {
        $parsed = StatusChangeText::parse($event->description);

        return new self(
            $event->code,
            $parsed['from'] ?? null,
            $parsed['to'] ?? null,
            $parsed['reason'] ?? $event->description,
            $event->starts_at->toIso8601ZuluString(),
            $event->author->username,
        );
    }
}
