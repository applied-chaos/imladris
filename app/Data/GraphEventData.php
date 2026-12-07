<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Records\ReviewState;
use App\Timeline\ActorSide;
use App\Timeline\EventBasis;
use App\Timeline\EventLinkRole;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Event linked to an Observation, with Clock Skew applied to its time. */
#[TypeScript]
final class GraphEventData extends Data
{
    /**
     * @param  EventLinkRole  $role  how the Event links this node
     * @param  ActorSide|null  $actor_side  null reads as unknown
     */
    public function __construct(
        public string $code,
        public string $title,
        public string $description,
        public string $time,
        public ReviewState $review_state,
        public PrincipalKind $author_kind,
        public EventLinkRole $role,
        public ?ActorSide $actor_side,
        public ?EventBasis $basis,
    ) {}
}
