<?php

declare(strict_types=1);

return [

    // Bundles up to this size are validated and applied inside the request; larger ones are queued for a worker (ADR 0015).
    'inline_max_bytes' => (int) env('IMPORT_INLINE_MAX_BYTES', 1024 * 1024),

    // Larger bundles are refused: split them into several Imports.
    'max_bytes' => (int) env('IMPORT_MAX_BYTES', 50 * 1024 * 1024),

    // Accepting more proposed claims than this is queued for a worker instead of running in the request.
    'accept_inline_max' => (int) env('IMPORT_ACCEPT_INLINE_MAX', 200),

    'job_timeout' => (int) env('IMPORT_JOB_TIMEOUT', 3600),

];
