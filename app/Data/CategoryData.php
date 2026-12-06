<?php

declare(strict_types=1);

namespace App\Data;

use App\Categories\Category;
use App\Categories\CategorySubject;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** @property string|null $kind the Observation Kind value; null for Events */
#[TypeScript]
final class CategoryData extends Data
{
    public function __construct(
        public string $id,
        public CategorySubject $subject,
        public ?string $kind,
        public string $name,
        public bool $retired,
        public int $version,
    ) {}

    public static function fromCategory(Category $category): self
    {
        return new self($category->id, $category->subject, $category->kind, $category->name, $category->retired, $category->version);
    }
}
