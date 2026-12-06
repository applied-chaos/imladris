<?php

declare(strict_types=1);

use App\Filters\Comparator;
use App\Filters\FilterException;
use App\Filters\FilterParser;

it('splits free text, phrases and terms', function (): void {
    $f = FilterParser::parse('kind:host -tag:noise "svchost exe" fs-01 author:"jane smith"');

    expect($f->text)->toBe(['svchost exe', 'fs-01'])
        ->and(array_map(fn ($t) => [$t->field, $t->value, $t->negated], $f->terms))
        ->toBe([['kind', 'host', false], ['tag', 'noise', true], ['author', 'jane smith', false]]);
});

it('reads comparators and ranges in the value', function (): void {
    $f = FilterParser::parse('tlp:>=amber tlp:<green created:2026-01-01..2026-02-01 updated:>2026-03-01 pap:<=red');

    expect(array_map(fn ($t) => $t->comparator, $f->terms))
        ->toBe([Comparator::Gte, Comparator::Lt, Comparator::Range, Comparator::Gt, Comparator::Lte])
        ->and($f->terms[2]->value)->toBe('2026-01-01')->and($f->terms[2]->upper)->toBe('2026-02-01');
});

it('keeps a quoted value literal, lower-cases field names, and nests colons in values', function (): void {
    $f = FilterParser::parse('Author:agent:triage-bot author:">=x" "a \"b\" c"');

    expect($f->terms[0]->field)->toBe('author')->and($f->terms[0]->value)->toBe('agent:triage-bot')
        ->and($f->terms[1]->comparator)->toBe(Comparator::Eq)->and($f->terms[1]->value)->toBe('>=x')
        ->and($f->text)->toBe(['a "b" c']);
});

it('is empty for blank input', function (): void {
    $f = FilterParser::parse("   \t ");
    expect($f->text)->toBe([])->and($f->terms)->toBe([]);
});

it('refuses empty values, empty comparators, half ranges and open quotes', function (string $input, ?string $field): void {
    $thrown = null;
    try {
        FilterParser::parse($input);
    } catch (FilterException $e) {
        $thrown = $e;
    }
    expect($thrown)->toBeInstanceOf(FilterException::class)->and($thrown?->field)->toBe($field);
})->with([
    ['kind:', 'kind'],
    ['tlp:>=', 'tlp'],
    ['created:2026-01-01..', 'created'],
    ['"unclosed phrase', null],
]);
