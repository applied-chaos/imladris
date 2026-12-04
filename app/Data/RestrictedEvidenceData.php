<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\Evidence;
use App\OpenApi\StringList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Restricted item as a member who is not named sees it: that it exists, and its hash. */
#[TypeScript]
final class RestrictedEvidenceData extends Data
{
    /**
     * @param  list<string>  $leads  Leads of the Incident, who can grant access
     * @param  list<string>  $named_members  filled in only for a Lead, who manages access
     */
    public function __construct(
        #[LiteralTypeScriptType('\'restricted\'')]
        public string $view,
        public string $code,
        public string $sha256,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $leads,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $named_members,
    ) {}

    /**
     * @param  list<string>  $leads
     * @param  list<string>  $namedMembers
     */
    public static function fromEvidence(Evidence $evidence, array $leads, array $namedMembers): self
    {
        return new self('restricted', $evidence->code, $evidence->sha256, $leads, $namedMembers);
    }
}
