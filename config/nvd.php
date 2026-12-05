<?php

declare(strict_types=1);

return [

    // Optional key for the CVE API (50 requests per 30 seconds instead of 5).
    'api_key' => env('NVD_API_KEY'),

    'feed_url' => env('NVD_FEED_URL', 'https://nvd.nist.gov/feeds/json/cve/2.0'),

    'api_url' => env('NVD_API_URL', 'https://services.nvd.nist.gov/rest/json/cves/2.0'),

    // 'daily' fetches the modified feed every day and re-checks the yearly feeds weekly (ADR 0035); anything else is off.
    'schedule' => env('REFERENCE_NVD_MIRROR'),

    // Username recorded as Author of scheduled refreshes; the oldest Admin when unset.
    'author' => env('NVD_AUTHOR'),

    'first_year' => 2002,
];
