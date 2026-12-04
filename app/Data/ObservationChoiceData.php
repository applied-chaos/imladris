<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Kind;
use App\Observations\Observation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A live Observation offered in a picker. */
#[TypeScript]
final class ObservationChoiceData extends Data
{
    public function __construct(public string $code, public Kind $kind, public string $name) {}

    /**
     * @param  iterable<Observation>  $observations
     * @return list<self>
     */
    public static function many(iterable $observations): array
    {
        $out = [];
        foreach ($observations as $o) {
            $out[] = self::of($o);
        }

        return $out;
    }

    public static function of(Observation $o): self
    {
        return new self($o->code, $o->kind, $o->name);
    }
}
