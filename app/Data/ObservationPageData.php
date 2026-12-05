<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Pap;
use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Observation record page. Events, Clock Skew, Merges and History load lazily through the API. */
#[TypeScript]
final class ObservationPageData extends Data
{
    /**
     * @param  list<ObservationRowData>  $children  Services and Files recorded on this Host
     * @param  list<ObservationRowData>  $installs
     * @param  list<ReachData>  $reach  on a Host the Exposures reaching it, on an Exposure the Hosts it reaches
     */
    public function __construct(
        public ObservationDetailData $observation,
        #[DataCollectionOf(ObservationRowData::class)]
        public array $children,
        #[DataCollectionOf(ObservationRowData::class)]
        public array $installs,
        #[DataCollectionOf(ReachData::class)]
        public array $reach,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        public bool $can_write,
        public bool $can_merge,
    ) {}
}
