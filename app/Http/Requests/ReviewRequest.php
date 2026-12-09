<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Assertions\Assertion;
use App\Http\Api\ApiException;
use App\Reviews\ReviewDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'based_on' => ['required', 'uuid'],
            'decision' => ['required', Rule::enum(ReviewDecision::class)],
            'rationale' => ['required', 'string', 'max:10000', 'regex:/\S/'],
            'superseded_by' => ['nullable', 'string', 'required_if:decision,supersede', 'prohibited_unless:decision,supersede'],
        ];
    }

    public function decision(): ReviewDecision
    {
        return ReviewDecision::from($this->string('decision')->toString());
    }

    /** The Assertion of the same Incident that replaces `$reviewed`, for a supersede. */
    public function replacement(Assertion $reviewed): ?Assertion
    {
        if ($this->decision() !== ReviewDecision::Supersede) {
            return null;
        }
        $replacement = Assertion::query()->where('incident_id', $reviewed->incident_id)->whereIdOrReference($this->string('superseded_by')->toString())->first();
        if ($replacement === null || $replacement->id === $reviewed->id) {
            throw new ApiException(422, 'validation.failed', 'The Review is invalid: see errors.', ['/superseded_by' => ['Name another Assertion of this Incident.']]);
        }

        return $replacement;
    }
}
