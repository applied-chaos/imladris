<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\RequestInput;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** Routes whose only input is the optional `as_of` instant. */
final class AsOfRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['as_of' => ['sometimes', 'date']];
    }

    public function asOf(): ?CarbonImmutable
    {
        return RequestInput::asOf($this);
    }
}
