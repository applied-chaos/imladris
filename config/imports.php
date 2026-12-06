<?php

declare(strict_types=1);

return [

    // Bundles up to this size are validated and applied inside the request; larger ones are queued for a worker (ADR 0015).
    'inline_max_bytes' => (int) env('IMPORT_INLINE_MAX_BYTES', 1024 * 1024),

    // Supported size: about 5,000 records in one Import (the queued job gets 3600 s and 1 GiB on the `imports` Horizon supervisor).
    // Larger bundles are refused: split them into several Imports.
    'max_bytes' => (int) env('IMPORT_MAX_BYTES', 50 * 1024 * 1024),

];
