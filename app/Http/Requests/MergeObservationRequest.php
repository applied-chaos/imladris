<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use App\Observations\Merge\Resolution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MergeObservationRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'into' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'version' => ['required', 'integer', 'min:1'],
            'into_version' => ['required', 'integer', 'min:1'],
            'resolutions' => ['sometimes', 'array'],
            'resolutions.*' => [Rule::enum(Resolution::class)],
            'citations' => ['required', 'array', 'min:1'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    /** @return array<string, Resolution> which value to keep for each field the two disagree on */
    public function resolutions(): array
    {
        $resolutions = [];
        $given = $this->input('resolutions', []);
        foreach (is_array($given) ? $given : [] as $field => $choice) {
            $resolutions[(string) $field] = Resolution::from(is_string($choice) ? $choice : '');
        }

        return $resolutions;
    }

    /** @return list<NewCitation> */
    public function citations(): array
    {
        $given = $this->validated('citations', []);

        return array_values(array_map(
            static fn (mixed $citation): NewCitation => NewCitation::fromInput(is_array($citation) ? $citation : []),
            is_array($given) ? $given : [],
        ));
    }
}
