<?php

declare(strict_types=1);

namespace App\Filters;

use Illuminate\Validation\ValidationException;
use RuntimeException;

/** A filter the grammar or a field refused. `field` is the field it names, or null for a grammar fault. */
final class FilterException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }

    public static function unknownField(string $field): self
    {
        return new self(sprintf('Unknown filter field "%s"', $field), $field);
    }

    public static function badValue(string $field, string $value): self
    {
        return new self(sprintf('Bad value "%s" for "%s"', $value, $field), $field);
    }

    /** The 422 every API and form answers with: `errors.filter`. */
    public function toValidation(): ValidationException
    {
        return ValidationException::withMessages(['filter' => [$this->getMessage()]]);
    }
}
