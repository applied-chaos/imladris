<?php

declare(strict_types=1);

namespace App\Stix;

use App\Categories\Category;
use App\Incidents\Incident;
use App\Records\Record;
use App\Tags\TagUse;

/** STIX `labels` for records: the Category plus only the Tags flagged exportable (ADR 0036). */
final class Labels
{
    /** @var array<string, list<string>>|null exportable Tag names by record id */
    private ?array $tags = null;

    /** @var array<string, string>|null Category names by id */
    private ?array $categories = null;

    public function __construct(private readonly Incident $incident) {}

    /** @return list<string> sorted, unique, possibly empty */
    public function for(Record $record): array
    {
        $labels = $this->tags()[$record->id] ?? [];
        $categoryId = $record->getAttribute('category_id');
        if (is_string($categoryId)) {
            $name = $this->categories()[$categoryId] ?? null;
            if ($name !== null) {
                $labels[] = $name;
            }
        }
        $labels = array_values(array_unique($labels));
        sort($labels);

        return $labels;
    }

    /** @return array<string, list<string>> */
    private function tags(): array
    {
        if ($this->tags !== null) {
            return $this->tags;
        }
        $this->tags = [];
        $uses = TagUse::query()->with('tag')->where('incident_id', $this->incident->id)
            ->whereHas('tag', static fn ($q) => $q->where('exportable', true))->get();
        foreach ($uses as $use) {
            if ($use->tag !== null) {
                $this->tags[$use->taggable_id][] = $use->tag->name;
            }
        }

        return $this->tags;
    }

    /** @return array<string, string> */
    private function categories(): array
    {
        if ($this->categories !== null) {
            return $this->categories;
        }
        $this->categories = [];
        foreach (Category::query()->get() as $category) {
            $this->categories[$category->id] = $category->name;
        }

        return $this->categories;
    }
}
