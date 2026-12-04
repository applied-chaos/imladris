<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Records\Tlp;
use App\Stix\StixSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ExportStixRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'ceiling' => ['sometimes', Rule::enum(Tlp::class)],
            'name_individuals' => ['sometimes', 'boolean'],
        ];
    }

    public function settings(): StixSettings
    {
        return StixSettings::fromArray($this->safe()->only(['ceiling', 'name_individuals']));
    }
}
