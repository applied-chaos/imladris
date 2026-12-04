<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\ExternalId;

/** How an item is named in a URL or body: REF- code, ATT&CK id or CVE id. */
final class ReferenceRef
{
    public const string PATTERN = '/^(REF-(TA|IS|AP|VU)-\d+|'.ExternalId::ATTACK_BODY.'|'.ExternalId::CVE_BODY.')$/i';

    /** The same, without delimiters, for route constraints. */
    public const string ROUTE = 'REF-(TA|IS|AP|VU)-\d+|'.ExternalId::ATTACK_BODY.'|(?i:'.ExternalId::CVE_BODY.')';
}
