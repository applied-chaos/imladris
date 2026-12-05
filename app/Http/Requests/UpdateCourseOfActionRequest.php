<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\ActionRelation;
use App\Actions\ActionStatus;
use App\Actions\NewActionTarget;
use App\Actions\NewCourseOfAction;
use App\Timeline\Rules\AwareTimestamp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateCourseOfActionRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => Version::rule(),
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'required', Rule::enum(ActionStatus::class)],
            'owner' => ['sometimes', 'nullable', 'string', 'max:200'],
            'due' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'done_at' => ['sometimes', 'nullable', new AwareTimestamp],
            'confidence' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'targets' => ['sometimes', 'array', 'max:200'],
            'targets.*' => ['array'],
            'targets.*.relation' => ['required', Rule::enum(ActionRelation::class)],
            'targets.*.code' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * Action columns for only the fields sent; `due`, `done_at`, `owner` and `confidence` take null to clear. `owner` is a username.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        $in = $this->validated();
        $columns = [];
        foreach (['name', 'owner', 'confidence'] as $field) {
            if (array_key_exists($field, $in)) {
                $columns[$field] = $in[$field];
            }
        }
        if (array_key_exists('description', $in)) {
            $columns['description'] = is_string($in['description']) ? $in['description'] : '';
        }
        if (is_string($in['status'] ?? null)) {
            $columns['status'] = ActionStatus::from($in['status']);
        }
        if (array_key_exists('due', $in)) {
            $columns['due'] = is_string($in['due']) ? CarbonImmutable::parse($in['due'])->startOfDay() : null;
        }
        if (array_key_exists('done_at', $in)) {
            $columns['done_at'] = is_string($in['done_at']) ? AwareTimestamp::read($in['done_at']) : null;
        }

        return $columns;
    }

    /** @return list<NewActionTarget>|null */
    public function targets(): ?array
    {
        $targets = $this->validated('targets');

        return $this->has('targets') && is_array($targets) ? NewCourseOfAction::targetsOf($targets) : null;
    }
}
