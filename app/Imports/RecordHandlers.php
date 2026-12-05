<?php

declare(strict_types=1);

namespace App\Imports;

use App\Imports\Types\ClockSkewHandler;
use App\Imports\Types\CourseOfActionHandler;
use App\Imports\Types\EventHandler;
use App\Imports\Types\FindingHandler;
use App\Imports\Types\IndicatorHandler;
use App\Imports\Types\ObservationHandler;
use App\Imports\Types\RecordHandler;
use App\Imports\Types\ReferenceLinkHandler;
use App\Imports\Types\RelationshipHandler;
use App\Imports\Types\VerdictHandler;
use InvalidArgumentException;

/**
 * Every bundle record type and the order they are applied in: Observations first. A Course of Action and an Indicator come before Findings, which can cite them. A Finding comes before Reference Links
 * because it can be their source; its own Citations wait for `settleLinks`. A new record type is one handler class added here; the rest of the pipeline reads this list.
 */
final class RecordHandlers
{
    /** @var list<RecordHandler>|null */
    private ?array $handlers = null;

    /** @return list<RecordHandler> */
    public function ordered(): array
    {
        return $this->handlers ??= [
            app(ObservationHandler::class),
            app(ClockSkewHandler::class),
            app(EventHandler::class),
            app(RelationshipHandler::class),
            app(VerdictHandler::class),
            app(CourseOfActionHandler::class),
            app(IndicatorHandler::class),
            app(FindingHandler::class),
            app(ReferenceLinkHandler::class),
        ];
    }

    public function for(RecordType $type): RecordHandler
    {
        foreach ($this->ordered() as $handler) {
            if ($handler->type() === $type) {
                return $handler;
            }
        }
        throw new InvalidArgumentException("No handler for {$type->value}");
    }
}
