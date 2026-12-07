<?php

declare(strict_types=1);

namespace App\Data;

use App\Timeline\ActorSide;
use App\Timeline\EventBasis;
use App\Timeline\EventTitle;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Finding or an Event in a Report. Every statement has at least one footnote. */
#[TypeScript]
final class ReportStatementData extends Data
{
    /**
     * @param  string|null  $time  Events only, Clock Skew applied
     * @param  list<int>  $footnotes  numbers into the Report's footnotes
     * @param  string  $title  the one-line heading; Reports stored before ADR 0038 lack it, so it is derived from `text`
     * @param  string  $context  plain text under the statement (the Hosts of an Event)
     * @param  ActorSide|null  $actor_side  Events only; Reports stored before ADR 0040 lack it
     * @param  EventBasis|null  $basis  Events only; Reports stored before ADR 0040 lack it
     */
    public function __construct(
        public string $code,
        public string $text,
        public string $detail,
        public ?string $time,
        public ?int $confidence,
        public array $footnotes,
        public string $title = '',
        public string $context = '',
        public ?string $category = null,
        public ?ActorSide $actor_side = null,
        public ?EventBasis $basis = null,
    ) {
        $this->title = $title === '' ? EventTitle::derive($text) : $title;
    }

    /** `actor attacker, basis measured`, or empty when neither is known. */
    public function actorAndBasis(): string
    {
        return implode(', ', array_filter([
            $this->actor_side === null ? '' : "actor {$this->actor_side->value}",
            $this->basis === null ? '' : "basis {$this->basis->value}",
        ]));
    }
}
