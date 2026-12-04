<?php

declare(strict_types=1);

namespace App\Timeline\Export;

interface Renderer
{
    public function render(ExportContext $ctx): string;
}
