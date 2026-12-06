<?php

declare(strict_types=1);

namespace App\Filters;

/** What the grammar says, before any field is looked up: free-text phrases (ANDed) and terms (ANDed). */
final readonly class ParsedFilter
{
    /**
     * @param  list<string>  $text
     * @param  list<Term>  $terms
     */
    public function __construct(public array $text = [], public array $terms = []) {}
}
