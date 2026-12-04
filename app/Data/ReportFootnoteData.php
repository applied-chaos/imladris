<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One source behind a Report statement. `kind` is `evidence` (a Citation of an item), `claim` (a Citation of another record) or `audit` (the audit log entry that recorded a status change). */
#[TypeScript]
final class ReportFootnoteData extends Data
{
    /**
     * @param  string  $reference  the Evidence, claim or Event code
     * @param  string  $title  Evidence title, claim text or audit note; empty for Restricted Evidence
     * @param  string  $sha256  of the Evidence; empty for other kinds
     * @param  string  $via  the claim that makes this Citation
     * @param  bool  $restricted  Restricted Evidence: code and hash only
     */
    public function __construct(
        public int $n,
        public string $kind,
        public string $reference,
        public string $title,
        public string $sha256,
        public string $stance,
        public string $locator,
        public string $excerpt,
        public string $via,
        public bool $restricted,
    ) {}
}
