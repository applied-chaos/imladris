<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Graph\RelationshipGraph;
use App\Graph\ReviewFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GraphRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'root' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'depth' => ['sometimes', 'integer', 'min:1', 'max:'.RelationshipGraph::MAX_DEPTH],
            'expand' => ['sometimes', 'array'],
            'expand.*' => ['string', 'regex:/^[A-Z]{2}-\d+$/'],
            'type' => ['sometimes', 'array'],
            'type.*' => ['string', 'max:64'],
            'since' => ['sometimes', 'date'],
            'until' => ['sometimes', 'date'],
            'review_state' => ['sometimes', Rule::enum(ReviewFilter::class)],
        ];
    }
}
