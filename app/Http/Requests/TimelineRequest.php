<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Assertions\Confidence;
use App\Entities\Entity;
use App\Reviews\ReviewStatus;
use App\Timeline\ItemKind;
use App\Timeline\TimelineFilter;
use App\Timeline\Track;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The query string of a timeline (the API and the page read the same one). */
final class TimelineRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'entity' => ['sometimes', 'nullable', 'string', 'max:64'],
            'kind' => ['sometimes', 'nullable', Rule::enum(ItemKind::class)],
            'track' => ['sometimes', 'nullable', Rule::enum(Track::class)],
            'type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'confidence' => ['sometimes', 'nullable', Rule::enum(Confidence::class)],
            'review_status' => ['sometimes', 'nullable', Rule::enum(ReviewStatus::class)],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'as_of' => ['sometimes', 'nullable', 'date'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'cursor' => ['sometimes', 'string'],
        ];
    }

    /** Whether the `entity` filter names an Entity that does not exist (then nothing matches). */
    public function entityUnknown(): bool
    {
        return $this->filled('entity') && $this->entity() === null;
    }

    public function filter(): TimelineFilter
    {
        return new TimelineFilter(
            $this->entity(),
            $this->filled('kind') ? ItemKind::from($this->string('kind')->toString()) : null,
            $this->filled('track') ? Track::from($this->string('track')->toString()) : null,
            $this->filled('type') ? $this->string('type')->toString() : null,
            $this->filled('confidence') ? Confidence::from($this->string('confidence')->toString()) : null,
            $this->filled('review_status') ? ReviewStatus::from($this->string('review_status')->toString()) : null,
            $this->instant('from'),
            $this->instant('to'),
            $this->instant('as_of'),
        );
    }

    private function entity(): ?Entity
    {
        return $this->filled('entity') ? Entity::findByIdOrReference($this->string('entity')->toString()) : null;
    }

    private function instant(string $key): ?CarbonImmutable
    {
        return $this->filled($key) ? CarbonImmutable::parse($this->string($key)->toString(), 'UTC') : null;
    }
}
