<?php

declare(strict_types=1);

namespace App\Data;

use App\Investigations\InvestigationLink;
use App\Investigations\InvestigationLinkKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Investigation's link to an Agent Run or an Assertion: exactly one of `agent_run_id` and `assertion_id` is set, by `kind`. */
#[TypeScript]
final class InvestigationLinkData extends Data
{
    public function __construct(
        public string $id,
        public InvestigationLinkKind $kind,
        public ?string $agent_run_id,
        public ?string $assertion_id,
        public string $linked_by,
        public string $created_at,
    ) {}

    /** The link must have its `author` loaded. */
    public static function fromLink(InvestigationLink $link): self
    {
        return new self($link->id, $link->kind, $link->agent_run_id, $link->assertion_id, $link->author->username, $link->created_at->toIso8601String());
    }
}
