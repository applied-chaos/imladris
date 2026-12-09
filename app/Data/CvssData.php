<?php

declare(strict_types=1);

namespace App\Data;

use App\Vulnerabilities\CvssSeverity;
use App\Vulnerabilities\CvssVector;
use App\Vulnerabilities\CvssVersion;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A CVSS base vector parsed: its version, metrics and, for 3.x, the base score and severity computed from it. A 4.0 vector has neither. */
#[TypeScript]
final class CvssData extends Data
{
    /** @param array<string, string> $metrics */
    public function __construct(
        public CvssVersion $version,
        public string $vector,
        #[LiteralTypeScriptType('Record<string, string>')]
        public array $metrics,
        public ?float $base_score,
        public ?CvssSeverity $severity,
    ) {}

    public static function fromVector(CvssVector $vector): self
    {
        return new self($vector->version, $vector->vector(), $vector->metrics, $vector->baseScore(), $vector->severity());
    }
}
