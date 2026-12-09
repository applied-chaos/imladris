<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Assertions\Confidence;
use App\Entities\Entities;
use App\Entities\Entity;
use App\Entities\IdentifierNamespace;
use App\Incidents\Incident;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use App\Search\Lookup;
use App\Search\SearchFilter;
use App\Search\SearchKind;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The query string of a search (the API and the page read the same one). */
final class SearchRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'namespace' => ['sometimes', 'nullable', 'required_with:identifier', Rule::enum(IdentifierNamespace::class)],
            'identifier' => ['sometimes', 'nullable', 'required_with:namespace', 'string', 'max:255', 'prohibits:entity'],
            'at' => ['sometimes', 'nullable', 'date'],
            'kind' => ['sometimes', 'nullable', Rule::enum(SearchKind::class)],
            'incident' => ['sometimes', 'nullable', 'string', 'max:64'],
            'entity' => ['sometimes', 'nullable', 'string', 'max:64'],
            'type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'confidence' => ['sometimes', 'nullable', Rule::enum(Confidence::class)],
            'disposition' => ['sometimes', 'nullable', Rule::enum(Disposition::class)],
            'review_status' => ['sometimes', 'nullable', Rule::enum(ReviewStatus::class)],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'cursor' => ['sometimes', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->filled('identifier') && $this->namespace()?->normalise($this->string('identifier')->toString()) === null) {
                $validator->errors()->add('identifier', "Not a valid {$this->namespace()?->value}.");
            }
        });
    }

    public function filter(): SearchFilter
    {
        $text = $this->filled('q') ? trim($this->string('q')->toString()) : null;
        $incident = $this->filled('incident') ? Incident::findByIdOrReference($this->string('incident')->toString()) : null;
        $entity = $this->filled('entity') ? Entity::findByIdOrReference($this->string('entity')->toString()) : null;
        $namespace = $this->namespace();

        return new SearchFilter(
            $text === '' ? null : $text,
            Lookup::parse($text),
            $this->filled('kind') ? SearchKind::from($this->string('kind')->toString()) : null,
            $incident,
            $entity === null ? null : app(Entities::class)->canonical($entity),
            $namespace,
            $namespace === null ? null : $namespace->normalise($this->string('identifier')->toString()),
            $this->instant('at'),
            $this->filled('type') ? $this->string('type')->toString() : null,
            $this->instant('from'),
            $this->instant('to'),
            $this->filled('confidence') ? Confidence::from($this->string('confidence')->toString()) : null,
            $this->filled('disposition') ? Disposition::from($this->string('disposition')->toString()) : null,
            $this->filled('review_status') ? ReviewStatus::from($this->string('review_status')->toString()) : null,
            ($this->filled('incident') && $incident === null) || ($this->filled('entity') && $entity === null),
        );
    }

    private function namespace(): ?IdentifierNamespace
    {
        return $this->filled('namespace') ? IdentifierNamespace::tryFrom($this->string('namespace')->toString()) : null;
    }

    private function instant(string $key): ?CarbonImmutable
    {
        return $this->filled($key) ? CarbonImmutable::parse($this->string($key)->toString(), 'UTC') : null;
    }
}
