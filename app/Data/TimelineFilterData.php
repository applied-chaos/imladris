<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use App\Records\ReviewState;
use App\Timeline\CitationFilter;
use App\Timeline\EventKind;
use App\Timeline\TimelineFilter;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TimelineFilterData extends Data
{
    /**
     * @param  list<string>  $review_state  proposed, accepted or rejected
     * @param  list<string>  $host  Host codes
     * @param  list<string>  $kind  Event kinds, any of
     * @param  list<string>  $user_account  User Account codes
     * @param  list<string>  $observation  linked to any of these Observation codes
     * @param  list<string>  $tag  carrying any of these Tag names
     * @param  string|null  $time_from  UTC, Clock Skew applied
     */
    public function __construct(
        #[StringList, LiteralTypeScriptType('("proposed" | "accepted" | "rejected")[]')]
        public array $review_state,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $host,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $user_account,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $observation,
        public ?string $time_from,
        public ?string $time_to,
        #[StringList, LiteralTypeScriptType('("authentication" | "execution" | "network" | "file" | "other" | "incident_status")[]')]
        public array $kind,
        public string $text,
        public string $threat_actor,
        public string $attack_pattern,
        public string $author,
        public CitationFilter $citations,
        public bool $include_host_ips,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $tag,
        public string $category,
        public bool $highlighted,
        public string $filter,
    ) {}

    public static function fromFilter(TimelineFilter $f): self
    {
        return new self(
            array_map(static fn (ReviewState $s): string => $s->value, $f->reviewStates),
            $f->hosts,
            $f->userAccounts,
            $f->observations,
            $f->from?->toIso8601ZuluString(),
            $f->to?->toIso8601ZuluString(),
            array_map(static fn (EventKind $k): string => $k->value, $f->kinds),
            $f->text,
            $f->threatActor,
            $f->attackPattern,
            $f->author,
            $f->citations,
            $f->hostIps,
            $f->tags,
            $f->category,
            $f->highlighted,
            $f->filter,
        );
    }
}
