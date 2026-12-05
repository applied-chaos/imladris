<?php

declare(strict_types=1);

namespace Tests\Support;

/** Recording Courses of Action through the API the way the Actions tests need them. */
final class ActionScene
{
    public const BASE = '/api/incidents/INC-0001/actions';

    /**
     * Records a Course of Action as the Analyst (or `$as`) and returns its code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function action(ObservationScene $s, array $attributes = [], ?Api $as = null): string
    {
        $code = ($as ?? $s->analyst)->post(self::BASE, ['name' => 'Isolate the file server', ...$attributes])->assertCreated()->json('action.code');
        assert(is_string($code));

        return $code;
    }
}
