<?php

declare(strict_types=1);

return [

    // The disk holding Evidence bytes: S3 in AWS, MinIO locally (ADR 0017).
    'disk' => env('EVIDENCE_DISK', 's3'),

    // Files up to this size go through the app and are hashed inline; larger ones go straight to S3.
    // PHP upload_max_filesize and post_max_size are set slightly above it (see the Dockerfile).
    'inline_threshold_bytes' => (int) env('EVIDENCE_INLINE_THRESHOLD_BYTES', 64 * 1024 * 1024),

    // Address clients use to reach S3 when it differs from the server's own (MinIO behind compose networking).
    'public_endpoint' => env('EVIDENCE_S3_PUBLIC_ENDPOINT'),

    'multipart' => [
        'part_bytes' => (int) env('EVIDENCE_MULTIPART_PART_BYTES', 64 * 1024 * 1024),
        'url_ttl_minutes' => (int) env('EVIDENCE_MULTIPART_URL_TTL_MINUTES', 720),
    ],

];
