<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Timeline export form: past jobs and the default Export Ceiling. */
#[TypeScript]
final class TimelineExportPageData extends Data
{
    /**
     * @param  list<TimelineExportData>  $exports
     * @param  array<string, mixed>  $filters  the Timeline filter carried in the query string, in the shape the export API takes
     */
    public function __construct(public Tlp $default_ceiling, public array $exports, public array $filters) {}
}
