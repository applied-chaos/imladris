<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Entities\Entity;
use App\Entities\EntityIdentifier;
use App\Entities\EntityKind;
use App\Entities\IdentifierNamespace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Split the route's Entity: the new Entity's kind and name, the identifiers to move (named by namespace, value and window), `based_on`
 * and why. A merged Entity takes only `based_on` and `reason`: splitting it undoes the merge.
 */
final class SplitEntityRequest extends FormRequest
{
    public function undoesMerge(): bool
    {
        $entity = $this->route('entity');

        return $entity instanceof Entity && $entity->merged_into !== null;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        if ($this->undoesMerge()) {
            return ['based_on' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:1000']];
        }

        return [
            'kind' => ['required', Rule::enum(EntityKind::class)],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'identifiers' => ['required', 'array', 'min:1', 'max:100'],
            'identifiers.*' => ['array'],
            'identifiers.*.namespace' => ['required', Rule::enum(IdentifierNamespace::class)],
            'identifiers.*.value' => ['required', 'string', 'max:255'],
            'identifiers.*.valid_from' => ['nullable', 'date'],
            'identifiers.*.valid_to' => ['nullable', 'date'],
            'based_on' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->undoesMerge()) {
                return;
            }
            foreach ($this->rows() as $i => $row) {
                $namespace = IdentifierNamespace::from($this->text($row, 'namespace'));
                if ($namespace->normalise($this->text($row, 'value')) === null) {
                    $validator->errors()->add("identifiers.{$i}.value", "Not a valid {$namespace->value}.");
                } elseif (($from = $this->time($row, 'valid_from')) !== null && ($to = $this->time($row, 'valid_to')) !== null && ! $from->lessThan($to)) {
                    $validator->errors()->add("identifiers.{$i}.valid_to", 'The window must end after it begins.');
                }
            }
        });
    }

    public function kind(): EntityKind
    {
        return EntityKind::from($this->string('kind')->toString());
    }

    public function name(): string
    {
        return trim($this->string('name')->toString());
    }

    public function description(): ?string
    {
        $description = trim($this->string('description')->toString());

        return $description === '' ? null : $description;
    }

    /**
     * The identifiers to find on the Entity. Their source text is a placeholder: the Entity's own is kept.
     *
     * @return list<EntityIdentifier>
     */
    public function moved(): array
    {
        return array_values(array_map(function (array $row): EntityIdentifier {
            $namespace = IdentifierNamespace::from($this->text($row, 'namespace'));
            $value = $namespace->normalise($this->text($row, 'value'));
            assert($value !== null);

            return new EntityIdentifier($namespace, $value, $this->time($row, 'valid_from'), $this->time($row, 'valid_to'), 'split');
        }, $this->rows()));
    }

    public function basedOn(): string
    {
        return $this->string('based_on')->toString();
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }

    /** @return array<array-key, array<string, mixed>> */
    private function rows(): array
    {
        $rows = $this->input('identifiers');
        assert(is_array($rows));

        /** @var array<array-key, array<string, mixed>> $rows */
        return $rows;
    }

    /** @param array<string, mixed> $row */
    private function text(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        assert(is_string($value));

        return $value;
    }

    /** @param array<string, mixed> $row */
    private function time(array $row, string $key): ?CarbonImmutable
    {
        $value = $row[$key] ?? null;

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC') : null;
    }
}
