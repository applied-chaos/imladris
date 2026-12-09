<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Entities\EntityKind;
use App\Estate\EstateFilter;
use App\Estate\StateDimension;
use App\Estate\StateValue;
use App\Incidents\Incident;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Estate overview's filters: `kind`, `q`, `incident` (reference or id), `pending` (only Entities with a proposal to review), `vulnerable` (only Entities with a Vulnerability Instance) and
 * one parameter per dimension (`compromise=confirmed`, `coverage=unknown`).
 */
final class EstateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = [
            'kind' => ['sometimes', 'nullable', Rule::enum(EntityKind::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'incident' => ['sometimes', 'nullable', 'string', 'max:100', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && $value !== '' && Incident::findByIdOrReference($value) === null) {
                    $fail('No such Incident.');
                }
            }],
            'pending' => ['sometimes', 'nullable', 'boolean'],
            'vulnerable' => ['sometimes', 'nullable', 'boolean'],
        ];
        foreach (StateDimension::cases() as $dimension) {
            $rules[$dimension->value] = ['sometimes', 'nullable', Rule::enum(StateValue::class)->only($this->readable($dimension))];
        }

        return $rules;
    }

    public function filter(): EstateFilter
    {
        $readings = [];
        foreach (StateDimension::cases() as $dimension) {
            if ($this->filled($dimension->value)) {
                $readings[] = [$dimension, StateValue::from($this->string($dimension->value)->toString())];
            }
        }

        return new EstateFilter(
            $this->filled('kind') ? EntityKind::from($this->string('kind')->toString()) : null,
            $this->filled('q') ? $this->string('q')->toString() : null,
            $this->filled('incident') ? Incident::findByIdOrReference($this->string('incident')->toString()) : null,
            $readings,
            $this->boolean('pending'),
            $this->boolean('vulnerable'),
        );
    }

    /** @return list<StateValue> */
    private function readable(StateDimension $dimension): array
    {
        return [StateValue::Unknown, ...$dimension->values()];
    }
}
