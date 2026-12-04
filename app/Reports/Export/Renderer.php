<?php

declare(strict_types=1);

namespace App\Reports\Export;

use App\Data\ReportContentData;
use App\Reports\IncidentReport;

interface Renderer
{
    public function render(IncidentReport $report, ReportContentData $content): string;
}
