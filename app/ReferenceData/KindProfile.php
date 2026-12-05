<?php

declare(strict_types=1);

namespace App\ReferenceData;

/** Everything that differs between Reference Data kinds, so no site switches on the kind itself. */
final readonly class KindProfile
{
    /**
     * @param  array<string, array{0: string, 1: StixShape}>  $attributes  attribute key => STIX property and shape
     * @param  list<string>  $imported  the attribute keys a STIX import reads
     * @param  list<string>  $stixExternalSources  STIX external reference sources holding the id; the first labels it on export
     * @param  string|null  $externalIdPattern  null when the kind has no external id
     * @param  bool  $namedByExternalId  the external id is the name (a CVE)
     * @param  bool  $keyedByExternalId  the natural key is the external id rather than the lower-cased name
     * @param  bool  $externalIdOptional  the item may have no external id; one that is given must still match the pattern
     * @param  list<string>  $localKeys  attribute keys another source writes (NVD), never mapped to a STIX property
     */
    public function __construct(
        public string $codePrefix,
        public int $codeWidth,
        public array $attributes,
        public array $imported,
        public ?string $externalIdPattern,
        public string $externalIdMessage,
        public array $stixExternalSources,
        public bool $namedByExternalId = false,
        public bool $keyedByExternalId = false,
        public bool $externalIdOptional = false,
        public array $localKeys = [],
    ) {}
}
