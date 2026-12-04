<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Evidence\EvidenceMeta;
use App\Evidence\EvidenceType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The provenance every Evidence upload records, whichever path its bytes take. */
abstract class EvidenceMetaRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    protected function metaRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::enum(EvidenceType::class)],
            'description' => ['nullable', 'string', 'max:10000'],
            'source_system' => ['required', 'string', 'max:500', 'regex:/\S/'],
            'collection_method' => ['required', 'string', 'max:500', 'regex:/\S/'],
            'collected_at' => ['required', 'date', 'regex:/(Z|[+-]\d{2}:?\d{2})$/'],
            'collected_by' => ['nullable', 'string'],
            'supersedes' => ['nullable', 'string', 'regex:/^EV-\d+$/'],
            'restricted_to' => ['nullable', 'array'],
            'restricted_to.*' => ['required', 'string'],
            'custody_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function meta(): EvidenceMeta
    {
        $type = $this->enum('type', EvidenceType::class);
        assert($type instanceof EvidenceType);

        return new EvidenceMeta(
            $this->string('title')->trim()->toString(),
            $type,
            $this->string('description')->toString(),
            $this->string('source_system')->trim()->toString(),
            $this->string('collection_method')->trim()->toString(),
            CarbonImmutable::parse($this->string('collected_at')->toString()),
            $this->filled('collected_by') ? $this->string('collected_by')->toString() : null,
            $this->filled('supersedes') ? $this->string('supersedes')->toString() : null,
            array_values(array_unique(array_filter((array) $this->input('restricted_to', []), is_string(...)))),
            $this->filled('custody_note') ? trim($this->string('custody_note')->toString()) : null,
        );
    }
}
