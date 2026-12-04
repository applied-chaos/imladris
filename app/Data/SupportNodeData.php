<?php

declare(strict_types=1);

namespace App\Data;

use App\Findings\Support\BranchEnd;
use App\Findings\Support\NodeKind;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SupportNodeData extends Data
{
    /**
     * @param  BranchEnd|null  $end  how this branch stops; null when it continues into `children`
     * @param  list<SupportNodeData>  $children
     */
    public function __construct(
        public string $code,
        public NodeKind $kind,
        public string $label,
        public bool $counted,
        public ?BranchEnd $end,
        #[DataCollectionOf(self::class)]
        public array $children,
    ) {}
}
