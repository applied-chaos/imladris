<?php

declare(strict_types=1);

namespace App\Categories;

use App\Models\Principal;
use App\Observations\Kind;
use App\Records\Record;
use App\Records\StaleRecord;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The Admin-managed Category lists and the rule for putting one on a record (ADR 0036). */
final class Categories
{
    /** @return Collection<int, Category> */
    public function list(?CategorySubject $subject = null, ?string $kind = null, bool $includeRetired = false): Collection
    {
        return Category::query()
            ->when($subject !== null, static fn ($q) => $q->where('subject', $subject))
            ->when($kind !== null, static fn ($q) => $q->where('kind', $kind))
            ->when(! $includeRetired, static fn ($q) => $q->where('retired', false))
            ->orderBy('subject')->orderBy('kind')->orderBy('name')->get();
    }

    public function find(CategorySubject $subject, ?string $kind, string $name): ?Category
    {
        return Category::query()->where('subject', $subject)->where('kind', $kind)->where('name', $name)->first();
    }

    /**
     * The id for a submitted name, or null to clear. A retired Category is accepted only when the record already holds it.
     *
     * @throws ValidationException
     */
    public function resolve(CategorySubject $subject, ?Kind $kind, ?string $name, ?string $currentId): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }
        $found = $this->find($subject, $kind?->value, $name);
        if ($found === null) {
            $what = $kind === null ? 'an Event' : "a {$kind->value}";
            throw ValidationException::withMessages(['category' => ["\"{$name}\" is not a Category for {$what}."]]);
        }
        if ($found->retired && $found->id !== $currentId) {
            throw ValidationException::withMessages(['category' => ["\"{$name}\" is retired and cannot be set."]]);
        }

        return $found->id;
    }

    /**
     * Name and retired flag of the Category on each record, by record id.
     *
     * @param  iterable<Record>  $records  with a `category_id` column
     * @return array<string, array{name: string, retired: bool}>
     */
    public function forRecords(iterable $records): array
    {
        $ids = [];
        foreach ($records as $record) {
            $id = $record->getAttribute('category_id');
            if (is_string($id)) {
                $ids[$record->id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $found = Category::query()->whereIn('id', array_values(array_unique($ids)))->get()->keyBy('id');
        $out = [];
        foreach ($ids as $recordId => $categoryId) {
            $category = $found[$categoryId] ?? null;
            if ($category !== null) {
                $out[$recordId] = ['name' => $category->name, 'retired' => $category->retired];
            }
        }

        return $out;
    }

    /** @throws ValidationException */
    public function add(CategorySubject $subject, ?Kind $kind, string $name, Principal $author): Category
    {
        if ($this->find($subject, $kind?->value, $name) !== null) {
            throw self::duplicate();
        }
        try {
            return Category::query()->create(['subject' => $subject, 'kind' => $kind?->value, 'name' => $name, 'retired' => false, 'author_id' => $author->id]);
        } catch (UniqueConstraintViolationException) {
            throw self::duplicate();
        }
    }

    /**
     * @throws StaleRecord
     * @throws NotFoundHttpException
     */
    public function setRetired(string $id, int $version, bool $retired, Principal $author): Category
    {
        $category = Category::query()->whereKey($id)->first() ?? throw new NotFoundHttpException('Category not found');

        return $category->change($version, ['retired' => $retired], $author);
    }

    private static function duplicate(): ValidationException
    {
        return ValidationException::withMessages(['name' => ['That Category already exists in this list.']]);
    }
}
