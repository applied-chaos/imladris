<?php

declare(strict_types=1);

namespace App\Http\Requests;

/** How an item is named in a URL or body: REF- code, ATT&CK id or CVE id. */
final class ReferenceRef
{
    public const string PATTERN = '/^(REF-(TA|IS|AP|VU)-\d+|T\d{4}(\.\d{3})?|CVE-\d{4}-\d{4,})$/i';

    /** The same, without delimiters, for route constraints. */
    public const string ROUTE = 'REF-(TA|IS|AP|VU)-\d+|T\d{4}(\.\d{3})?|(?i:CVE)-\d{4}-\d{4,}';
}
