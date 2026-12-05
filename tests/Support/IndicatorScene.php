<?php

declare(strict_types=1);

namespace Tests\Support;

/** Recording Indicators through the API the way the Indicators tests need them. */
final class IndicatorScene
{
    public const BASE = '/api/incidents/INC-0001/indicators';

    public const PATTERN = "[ipv4-addr:value = '203.0.113.9']";

    /**
     * Records an Indicator as the Analyst (or `$as`) and returns its code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function indicator(ObservationScene $s, array $attributes = [], ?Api $as = null): string
    {
        $code = ($as ?? $s->analyst)->post(self::BASE, ['name' => 'C2 address', 'pattern_type' => 'stix', 'pattern' => self::PATTERN, ...$attributes])->assertCreated()->json('indicator.code');
        assert(is_string($code));

        return $code;
    }
}
