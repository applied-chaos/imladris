<?php

declare(strict_types=1);

use App\Indicators\InvalidStixPattern;
use App\Indicators\StixPattern;

/** @return array{valid: list<string>, invalid: list<array{pattern: string, column: int}>} */
function stixPatternExamples(): array
{
    $json = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/stix-patterns/examples.json'), true);
    assert(is_array($json));
    /** @var array{valid: list<string>, invalid: list<array{pattern: string, column: int}>} $json */

    return $json;
}

it('accepts every valid OASIS example and canonicalises idempotently', function (string $pattern): void {
    $canonical = StixPattern::canonical($pattern);

    expect(StixPattern::canonical($canonical))->toBe($canonical)
        ->and(StixPattern::validate($pattern))->toBeNull();
})->with(stixPatternExamples()['valid']);

it('reports the column of each invalid example', function (string $pattern, int $column): void {
    try {
        StixPattern::canonical($pattern);
    } catch (InvalidStixPattern $e) {
        expect($e->column)->toBe($column)->and($e->getMessage())->not->toBe('');

        return;
    }
    throw new RuntimeException("Accepted: {$pattern}");
})->with(array_map(static fn (array $c): array => [$c['pattern'], $c['column']], stixPatternExamples()['invalid']));

it('normalises whitespace, quoting and boolean case', function (): void {
    expect(StixPattern::canonical("  [ file:hashes . 'MD5'='x'AND  file:name  IN ( 'a' ,'b' ) ]  FOLLOWEDBY\n[x-a-b:c = FALSE]  "))
        ->toBe("[file:hashes.MD5 = 'x' AND file:name IN ('a', 'b')] FOLLOWEDBY [x-a-b:c = false]")
        ->and(StixPattern::canonical("[file:name = 'a\\\\b\\'c']"))->toBe("[file:name = 'a\\\\b\\'c']");
});

it('caps length and nesting', function (): void {
    expect(StixPattern::validate("[file:name = '".str_repeat('a', StixPattern::MAX_BYTES)."']"))->not->toBeNull()
        ->and(StixPattern::validate(str_repeat('(', 200)."[file:name = 'a']".str_repeat(')', 200)))->not->toBeNull()
        ->and(StixPattern::validate(str_repeat('(', 20)."[file:name = 'a']".str_repeat(')', 20)))->toBeNull();
});

it('parses a long flat pattern in linear time', function (): void {
    $pattern = '['.implode(' OR ', array_fill(0, 3000, "file:name = 'a'")).']';
    $start = microtime(true);

    expect(StixPattern::validate($pattern))->toBeNull()
        ->and(microtime(true) - $start)->toBeLessThan(2.0);
});
