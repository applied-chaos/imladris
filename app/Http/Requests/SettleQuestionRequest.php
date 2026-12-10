<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Investigations\OpenQuestionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Moving an Open Question to a status, with the answer for `answered`, from the `version` the caller read. */
final class SettleQuestionRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(OpenQuestionStatus::class)],
            'answer' => ['nullable', 'string', 'max:4000'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function status(): OpenQuestionStatus
    {
        return OpenQuestionStatus::from($this->string('status')->toString());
    }

    public function answer(): ?string
    {
        $answer = $this->input('answer');

        return is_string($answer) && trim($answer) !== '' ? trim($answer) : null;
    }
}
