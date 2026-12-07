<?php

declare(strict_types=1);

namespace App\Filters;

use App\Categories\Category;
use App\Categories\CategorySubject;
use App\Data\FilterFieldData;
use App\Data\FilterFieldsData;
use App\Imports\Import;
use App\Incidents\Incident;
use App\Incidents\IncidentMember;
use App\Models\Principal;
use App\Tags\Tag;

/**
 * Describes a list's filter fields for autocomplete: the registry's own values, plus the Incident's Tags, members,
 * Imports and Categories for the fields that name them.
 */
final class FieldDescriptions
{
    public function describe(FilterList $list, Incident $incident, Principal $viewer): FilterFieldsData
    {
        $fields = [];
        foreach ($list->fields($viewer) as $field) {
            $fields[] = new FilterFieldData(
                $field->name,
                $field->values !== [] ? $field->values : $this->incidentValues($field->name, $list, $incident),
                $field->hint,
                $field->comparators !== [],
            );
        }

        return new FilterFieldsData($list, $fields);
    }

    /** @return list<string> */
    private function incidentValues(string $field, FilterList $list, Incident $incident): array
    {
        return match ($field) {
            'tag' => $this->tags($incident),
            'author', 'agent' => [...$this->members($incident), 'agent'],
            'owner' => [...$this->members($incident), 'none'],
            'import' => $this->imports($incident),
            'category' => $this->categories($list),
            default => [],
        };
    }

    /** @return list<string> */
    private function tags(Incident $incident): array
    {
        /** @var list<string> */
        return Tag::query()->where(static fn ($q) => $q->whereNull('incident_id')->orWhere('incident_id', $incident->id))
            ->orderBy('name')->distinct()->pluck('name')->all();
    }

    /** @return list<string> */
    private function members(Incident $incident): array
    {
        /** @var list<string> */
        return Principal::query()->whereIn('id', IncidentMember::query()->where('incident_id', $incident->id)->select('principal_id'))
            ->orderBy('username')->pluck('username')->all();
    }

    /** @return list<string> */
    private function imports(Incident $incident): array
    {
        /** @var list<string> */
        return Import::query()->where('incident_id', $incident->id)->orderByDesc('code')->limit(50)->pluck('code')->all();
    }

    /** @return list<string> */
    private function categories(FilterList $list): array
    {
        $subjects = match ($list) {
            FilterList::Observations => [CategorySubject::Observation],
            FilterList::Review => [CategorySubject::Observation, CategorySubject::Event],
            default => [],
        };
        if ($subjects === []) {
            return [];
        }

        /** @var list<string> */
        return Category::query()->whereIn('subject', array_map(static fn (CategorySubject $s): string => $s->value, $subjects))
            ->where('retired', false)->orderBy('name')->distinct()->pluck('name')->all();
    }
}
