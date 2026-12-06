<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Citations\NewCitation;
use App\Timeline\EventKind;
use App\Timeline\NewEvent;
use App\Timeline\Precision;
use App\Timeline\Rules\AwareTimestamp;
use App\Timeline\Rules\SourceZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreEventRequest extends FormRequest
{
    public const string PLAIN_LINE = '/^[^\\x00-\\x1F\\x7F]*$/u';

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:1', 'max:200', 'regex:'.self::PLAIN_LINE],
            'description' => ['nullable', 'string', 'max:20000'],
            'time' => ['required', new AwareTimestamp],
            'end_time' => ['nullable', new AwareTimestamp],
            'kind' => ['sometimes', Rule::enum(EventKind::class)->except(EventKind::IncidentStatus)],
            'precision' => ['sometimes', Rule::enum(Precision::class)],
            'category' => ['sometimes', 'nullable', 'string', 'max:50'],
            'original_timestamp' => ['nullable', 'string', 'max:200'],
            'source_zone' => ['sometimes', new SourceZone],
            'observations' => ['sometimes', 'array', 'max:200'],
            'observations.*' => ['string', 'regex:/^[A-Z]{2}-\d+$/'],
            'threat_actors' => ['sometimes', 'array', 'max:200'],
            'threat_actors.*' => ['string', 'regex:/^TA-\d+$/'],
            'attack_patterns' => ['sometimes', 'array', 'max:200'],
            'attack_patterns.*' => ['string', 'max:64'],
            'software' => ['sometimes', 'array', 'max:200'],
            'software.*' => ['string', 'max:64'],
            'citations' => ['sometimes', 'array', 'max:200'],
            'citations.*' => ['array'],
            ...NewCitation::rules('citations.*.'),
        ];
    }

    public function event(): NewEvent
    {
        return NewEvent::fromInput($this->validated());
    }
}
