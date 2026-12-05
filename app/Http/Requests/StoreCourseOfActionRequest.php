<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\ActionRelation;
use App\Actions\ActionStatus;
use App\Actions\NewCourseOfAction;
use App\Citations\NewCitation;
use App\Timeline\Rules\AwareTimestamp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCourseOfActionRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', Rule::enum(ActionStatus::class)],
            'owner' => ['nullable', 'string', 'max:200'],
            'due' => ['nullable', 'date_format:Y-m-d'],
            'done_at' => ['nullable', new AwareTimestamp],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'targets' => ['sometimes', 'array', 'max:200'],
            'targets.*' => ['array'],
            'targets.*.relation' => ['required', Rule::enum(ActionRelation::class)],
            'targets.*.code' => ['required', 'string', 'max:64'],
            'citations' => ['sometimes', 'array', 'max:200'],
            'citations.*' => ['array'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    public function action(): NewCourseOfAction
    {
        return NewCourseOfAction::fromInput($this->validated());
    }
}
