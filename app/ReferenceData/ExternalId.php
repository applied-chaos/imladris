<?php

declare(strict_types=1);

namespace App\ReferenceData;

/** The id formats of the outside registries Reference Data is keyed on, so every parser and route agrees. */
final class ExternalId
{
    /** ATT&CK technique or sub-technique, e.g. T1110.003. */
    public const string ATTACK_BODY = 'T\d{4}(\.\d{3})?';

    /** CVE, e.g. CVE-2020-0796. */
    public const string CVE_BODY = 'CVE-\d{4}-\d{4,}';

    public const string SOFTWARE_BODY = 'S\d{4}';

    public const string ATTACK = '/^'.self::ATTACK_BODY.'$/';

    public const string CVE = '/^'.self::CVE_BODY.'$/';

    public const string SOFTWARE = '/^'.self::SOFTWARE_BODY.'$/';
}
