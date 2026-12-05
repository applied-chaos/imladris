<?php

declare(strict_types=1);

namespace App\Data;

use App\Nvd\NvdMirrorRun;
use App\ReferenceData\ImportStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One NVD Mirror run; poll it until `status` is succeeded or failed. */
#[TypeScript]
final class NvdRunData extends Data
{
    public function __construct(
        public string $id,
        public ImportStatus $status,
        public ?string $started_at,
        public ?string $finished_at,
        public ?string $message,
    ) {}

    public static function fromRun(NvdMirrorRun $run): self
    {
        return new self($run->id, $run->status, $run->started_at?->toIso8601String(), $run->finished_at?->toIso8601String(), $run->message);
    }
}
