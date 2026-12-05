<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\ReferenceData\ExternalId;

final class ReferenceRef
{
    public const string PATTERN = '/^(REF-(TA|IS|AP|VU|MA|TL)-\d+|'.ExternalId::ATTACK_BODY.'|'.ExternalId::SOFTWARE_BODY.'|'.ExternalId::CVE_BODY.')$/i';

    /** The same, without delimiters, for route constraints. */
    public const string ROUTE = 'REF-(TA|IS|AP|VU|MA|TL)-\d+|'.ExternalId::ATTACK_BODY.'|'.ExternalId::SOFTWARE_BODY.'|(?i:'.ExternalId::CVE_BODY.')';
}
