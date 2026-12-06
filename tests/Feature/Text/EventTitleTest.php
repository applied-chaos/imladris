<?php

declare(strict_types=1);

use App\Timeline\EventTitle;

it('derives a title from the first meaningful line', function (string $description, string $title): void {
    expect(EventTitle::derive($description))->toBe($title);
})->with([
    'plain' => ['Beacon to 10.0.0.5', 'Beacon to 10.0.0.5'],
    'heading' => ["\n\n# Lateral movement\nmore", 'Lateral movement'],
    'quote' => ['> Quoted **alert**', 'Quoted alert'],
    'bullet' => ['- first step', 'first step'],
    'star bullet' => ['* first step', 'first step'],
    'numbered' => ['1. Logon', 'Logon'],
    'task' => ['- [x] Isolated host', 'Isolated host'],
    'task unchecked' => ['[ ] Isolate host', 'Isolate host'],
    'emphasis and code' => ['Ran `whoami` and _cmd_ __now__', 'Ran whoami and cmd now'],
    'link' => ['See [the report](https://example.org/x) today', 'See the report today'],
    'whitespace' => ["  spaced \t out  ", 'spaced out'],
    'skips fence' => ["```\n---\nreal line", 'real line'],
    'empty' => ['', 'Untitled event'],
    'blank lines' => ["\n  \n", 'Untitled event'],
    'markers only' => ['###', 'Untitled event'],
]);

it('cuts long text on a word boundary within 200 characters', function (): void {
    $title = EventTitle::derive(str_repeat('alpha ', 60));

    expect(mb_strlen($title))->toBeLessThanOrEqual(200)->and($title)->toEndWith('alpha…');
    expect(mb_strlen(EventTitle::derive(str_repeat('x', 500))))->toBe(200);
    expect(EventTitle::derive(str_repeat('a', 200)))->toBe(str_repeat('a', 200));
});

it('prefers a given title', function (): void {
    expect(EventTitle::resolve(' Given ', 'Other'))->toBe('Given')
        ->and(EventTitle::resolve('  ', '# Derived'))->toBe('Derived')
        ->and(EventTitle::resolve(null, ''))->toBe('Untitled event');
});
