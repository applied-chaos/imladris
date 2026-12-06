<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Timeline\EventKind;
use App\Timeline\NewEvent;
use App\Timeline\Precision;
use App\Timeline\Rules\AwareTimestamp;
use App\Timeline\Rules\SourceZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateEventRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => Version::rule(),
            'title' => ['sometimes', 'required', 'string', 'min:1', 'max:200', 'regex:'.StoreEventRequest::PLAIN_LINE],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'time' => ['sometimes', 'required', new AwareTimestamp],
            'end_time' => ['sometimes', 'nullable', new AwareTimestamp],
            'kind' => ['sometimes', 'required', Rule::enum(EventKind::class)->except(EventKind::IncidentStatus)],
            'precision' => ['sometimes', 'required', Rule::enum(Precision::class)],
            'category' => ['sometimes', 'nullable', 'string', 'max:50'],
            'original_timestamp' => ['sometimes', 'nullable', 'string', 'max:200'],
            'source_zone' => ['sometimes', 'required', new SourceZone],
            'observations' => ['sometimes', 'array', 'max:200'],
            'observations.*' => ['string', 'regex:/^[A-Z]{2}-\d+$/'],
            'threat_actors' => ['sometimes', 'array', 'max:200'],
            'threat_actors.*' => ['string', 'regex:/^TA-\d+$/'],
            'attack_patterns' => ['sometimes', 'array', 'max:200'],
            'attack_patterns.*' => ['string', 'max:64'],
            'software' => ['sometimes', 'array', 'max:200'],
            'software.*' => ['string', 'max:64'],
        ];
    }

    /**
     * Event columns for only the fields sent; `end_time: null` makes it a point in time.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        $in = $this->validated();
        $columns = [];
        foreach (['title', 'kind', 'precision', 'source_zone', 'category'] as $field) {
            if (array_key_exists($field, $in)) {
                $columns[$field] = $in[$field];
            }
        }
        if (array_key_exists('description', $in)) {
            $columns['description'] = is_string($in['description']) ? $in['description'] : '';
        }
        if (array_key_exists('original_timestamp', $in)) {
            $columns['original_timestamp'] = is_string($in['original_timestamp']) ? $in['original_timestamp'] : '';
        }
        if (is_string($in['time'] ?? null)) {
            $columns['starts_at'] = AwareTimestamp::read($in['time']);
        }
        if (array_key_exists('end_time', $in)) {
            $columns['ends_at'] = is_string($in['end_time']) ? AwareTimestamp::read($in['end_time']) : null;
        }

        return $columns;
    }

    /** @return list<string>|null */
    public function observations(): ?array
    {
        return $this->has('observations') ? NewEvent::codes($this->validated('observations')) : null;
    }

    /** @return list<string>|null */
    public function attackPatterns(): ?array
    {
        return $this->has('attack_patterns') ? NewEvent::codes($this->validated('attack_patterns')) : null;
    }

    /** @return list<string>|null */
    public function software(): ?array
    {
        return $this->has('software') ? NewEvent::codes($this->validated('software')) : null;
    }

    /** @return list<string>|null */
    public function threatActors(): ?array
    {
        return $this->has('threat_actors') ? NewEvent::codes($this->validated('threat_actors')) : null;
    }
}
