<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\ActionContent;
use App\Actions\ActionPurpose;
use App\Actions\ActionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A request body that is one Action's full content plus the reason for recording it. */
abstract class ActionContentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'summary' => ['required', 'string', 'max:500', 'regex:/\S/'],
            'actor' => ['required', 'string', 'max:200', 'regex:/\S/'],
            'purpose' => ['required', Rule::enum(ActionPurpose::class)],
            'status' => ['required', Rule::enum(ActionStatus::class)],
            'outcome' => ['nullable', 'string', 'max:2000'],
            'occurred' => ['sometimes', 'nullable', 'array:earliest,latest,source_timestamp'],
            'occurred.earliest' => ['nullable', 'date'],
            'occurred.latest' => ['nullable', 'date', 'after_or_equal:occurred.earliest'],
            'occurred.source_timestamp' => ['nullable', 'string', 'max:200'],
            'targets' => ['required', 'array', 'min:1', 'max:200'],
            'targets.*' => ['required', 'string', 'max:100'],
            'supporting_observations' => ['sometimes', 'array', 'max:200'],
            'supporting_observations.*' => ['required', 'string', 'max:100'],
            'reason' => $this->reasonRules(),
        ];
    }

    /** @return list<string> */
    abstract protected function reasonRules(): array;

    public function content(): ActionContent
    {
        $time = static fn (mixed $value): ?CarbonImmutable => is_string($value) && $value !== '' ? new CarbonImmutable($value) : null;
        $text = static fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null;
        /** @var list<string> $targets */
        $targets = $this->array('targets');
        /** @var list<string> $observations */
        $observations = $this->array('supporting_observations');

        return new ActionContent(
            trim($this->string('summary')->toString()),
            trim($this->string('actor')->toString()),
            ActionPurpose::from($this->string('purpose')->toString()),
            ActionStatus::from($this->string('status')->toString()),
            $text($this->input('outcome')),
            $time($this->input('occurred.earliest')),
            $time($this->input('occurred.latest')),
            $text($this->input('occurred.source_timestamp')),
            $targets,
            $observations,
        );
    }

    public function reason(): ?string
    {
        $reason = $this->input('reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }
}
