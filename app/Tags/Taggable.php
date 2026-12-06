<?php

declare(strict_types=1);

namespace App\Tags;

use App\Observations\Observation;
use App\Records\Record;
use App\Timeline\Event;
use InvalidArgumentException;

/** The record types that take Tags (ADR 0036); a type is added here, then to its Data objects. */
enum Taggable: string
{
    case Event = 'event';
    case Observation = 'observation';

    /** @return class-string<Record> */
    public function model(): string
    {
        return match ($this) {
            self::Event => Event::class,
            self::Observation => Observation::class,
        };
    }

    public static function of(Record $record): self
    {
        foreach (self::cases() as $case) {
            if ($record instanceof ($case->model())) {
                return $case;
            }
        }

        throw new InvalidArgumentException($record::class.' cannot be tagged.');
    }
}
