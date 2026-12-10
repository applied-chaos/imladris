<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Investigations\InvestigationContent;
use App\Investigations\InvestigationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** A request body that is one Investigation's full content plus the reason for recording it. */
abstract class InvestigationContentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:1000', 'regex:/\S/'],
            'entities' => ['sometimes', 'array', 'max:200'],
            'entities.*' => ['required', 'string', 'max:100'],
            'window' => ['sometimes', 'nullable', 'array:from,until'],
            'window.from' => ['nullable', 'date'],
            'window.until' => ['nullable', 'date', 'after_or_equal:window.from'],
            'conclusion' => ['nullable', 'string', 'max:4000'],
            'reason' => $this->reasonRules(),
        ];
    }

    /** @return list<string> */
    abstract protected function reasonRules(): array;

    abstract protected function status(): InvestigationStatus;

    public function content(): InvestigationContent
    {
        $time = static fn (mixed $value): ?CarbonImmutable => is_string($value) && $value !== '' ? new CarbonImmutable($value) : null;
        $conclusion = $this->input('conclusion');
        /** @var list<string> $entities */
        $entities = $this->array('entities');

        return new InvestigationContent(
            trim($this->string('question')->toString()),
            $this->status(),
            $entities,
            $time($this->input('window.from')),
            $time($this->input('window.until')),
            is_string($conclusion) && trim($conclusion) !== '' ? trim($conclusion) : null,
        );
    }

    public function reason(): ?string
    {
        $reason = $this->input('reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }
}
