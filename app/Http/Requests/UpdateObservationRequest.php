<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Observations\ObservationFields;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateObservationRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['version' => ['required', 'integer', 'min:1'], ...ObservationFields::rules()];
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        $changes = [];
        foreach ($this->safe()->except('version') as $field => $value) {
            $changes[(string) $field] = $value;
        }

        return $changes;
    }
}
