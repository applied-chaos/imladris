<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Pap;
use App\Records\Tlp;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MarkingsPageData extends Data
{
    /**
     * @param  list<MarkingRowData>  $rows  records with an override of their own, by code
     * @param  int  $inheriting  live records that follow the Incident default
     * @param  bool  $can_edit  Analyst or above
     * @param  bool  $can_loosen  a Lead who is a person
     */
    public function __construct(
        public Tlp $default_tlp,
        public Pap $default_pap,
        public array $rows,
        public int $inheriting,
        public bool $can_edit,
        public bool $can_loosen,
    ) {}
}
