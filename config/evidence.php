<?php

declare(strict_types=1);

return [
    // Browsers and the CLI upload to this address; it differs from AWS_ENDPOINT when the app reaches S3 over an internal name.
    'public_endpoint' => env('EVIDENCE_S3_PUBLIC_ENDPOINT') ?: env('AWS_ENDPOINT'),

    // Buckets whose objects may be registered by URI; none by default, so the app's own credentials read nothing else.
    'import_buckets' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('EVIDENCE_IMPORT_BUCKETS', ''))))),

    // S3 needs parts of at least 5 MiB (the last may be smaller) and at most 10,000 of them; Intake grows this for huge files.
    'part_size' => (int) env('EVIDENCE_PART_SIZE', 64 * 1024 * 1024),
    'upload_url_minutes' => 60,

    // The most one range read returns, so a read never loads a whole large object into memory.
    'max_read_bytes' => (int) env('EVIDENCE_MAX_READ_BYTES', 8 * 1024 * 1024),

    // An upload not completed this many hours after its last change is failed and its parts freed.
    'upload_expiry_hours' => (int) env('EVIDENCE_UPLOAD_EXPIRY_HOURS', 24 * 7),

    // A multipart upload no Item names is aborted once this old; younger ones may be a registration still writing its row.
    'orphan_upload_minutes' => 60,

    // A verifying Item untouched this long is queued again; a duplicate run is dropped while the first still holds its lock.
    'stall_minutes' => 60,
];
