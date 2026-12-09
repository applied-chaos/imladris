<?php

declare(strict_types=1);

namespace App\Estate;

use App\Assertions\AssertionPayload;
use App\Assertions\AssertionType;

/** The dimension and value an `entity_state` Assertion Revision gives, read from its validated `details`. */
final readonly class EntityState
{
    public function __construct(public StateDimension $dimension, public StateValue $value) {}

    /** Null for any other type, and for details that do not name a dimension and one of its values (only a schema bug could produce those). */
    public static function of(AssertionPayload $payload): ?self
    {
        if ($payload->type !== AssertionType::EntityState) {
            return null;
        }
        $dimension = StateDimension::tryFrom(is_string($payload->details['dimension'] ?? null) ? $payload->details['dimension'] : '');
        $value = StateValue::tryFrom(is_string($payload->details['value'] ?? null) ? $payload->details['value'] : '');

        return $dimension !== null && $value !== null && in_array($value, $dimension->values(), true) ? new self($dimension, $value) : null;
    }
}
