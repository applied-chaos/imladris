<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Indicators\IndicatorRelation;
use App\Indicators\IndicatorType;
use App\Indicators\NewIndicator;
use App\Indicators\NewIndicatorLink;
use App\Indicators\Tactic;
use App\Timeline\Rules\AwareTimestamp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateIndicatorRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'version' => Version::rule(),
            // A rule is fixed once recorded (ADR 0033); a new rule is a new Indicator.
            'pattern' => ['prohibited'],
            'pattern_type' => ['prohibited'],
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'pattern_version' => ['sometimes', 'nullable', 'string', 'max:20'],
            'valid_from' => ['sometimes', 'required', new AwareTimestamp],
            'valid_until' => ['sometimes', 'nullable', new AwareTimestamp],
            'indicator_types' => ['sometimes', 'array', 'max:20'],
            'indicator_types.*' => [Rule::enum(IndicatorType::class)],
            'kill_chain_phases' => ['sometimes', 'array', 'max:20'],
            'kill_chain_phases.*' => [Rule::enum(Tactic::class)],
            'confidence' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'links' => ['sometimes', 'array', 'max:200'],
            'links.*' => ['array'],
            'links.*.relation' => ['required', Rule::enum(IndicatorRelation::class)],
            'links.*.code' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * Indicator columns for only the fields sent; `valid_until`, `confidence` and `pattern_version` take null to clear.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        $in = $this->validated();
        $columns = [];
        foreach (['name', 'confidence', 'pattern_version'] as $field) {
            if (array_key_exists($field, $in)) {
                $columns[$field] = $in[$field];
            }
        }
        if (array_key_exists('description', $in)) {
            $columns['description'] = is_string($in['description']) ? $in['description'] : '';
        }
        foreach (['valid_from', 'valid_until'] as $field) {
            if (array_key_exists($field, $in)) {
                $columns[$field] = is_string($in[$field]) ? AwareTimestamp::read($in[$field]) : null;
            }
        }
        if (array_key_exists('indicator_types', $in)) {
            $columns['indicator_types'] = array_map(static fn (IndicatorType $t): string => $t->value, NewIndicator::typesOf($in['indicator_types']));
        }
        if (array_key_exists('kill_chain_phases', $in)) {
            $columns['kill_chain_phases'] = array_map(static fn (Tactic $t): string => $t->value, NewIndicator::phasesOf($in['kill_chain_phases']));
        }

        return $columns;
    }

    /** @return list<NewIndicatorLink>|null */
    public function links(): ?array
    {
        $links = $this->validated('links');

        return $this->has('links') && is_array($links) ? NewIndicator::linksOf($links) : null;
    }
}
