<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Everything that has left, or is leaving, one Incident, newest first. */
#[TypeScript]
final class ExportsPageData extends Data
{
    /**
     * @param  Tlp  $default_ceiling  the Incident default TLP, used when a request names no ceiling
     * @param  list<StixExportData>  $stix
     * @param  list<BundleExportData>  $bundles  empty unless the reader is a Lead
     * @param  list<TimelineExportData>  $timeline
     * @param  list<ReportExportData>  $reports
     * @param  bool  $can_bundle  a Lead who is a person
     * @param  bool  $can_name_individuals  a Lead who is a person
     * @param  bool  $closed  the Incident is closed (exports still work)
     */
    public function __construct(
        public Tlp $default_ceiling,
        public array $stix,
        public array $bundles,
        public array $timeline,
        public array $reports,
        public bool $can_bundle,
        public bool $can_name_individuals,
        public bool $closed,
    ) {}
}
