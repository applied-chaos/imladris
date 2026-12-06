<?php

declare(strict_types=1);

use App\Text\Markdown;

it('renders empty to empty', function (): void {
    expect(Markdown::toHtml(''))->toBe('')->and(Markdown::toHtml("  \n"))->toBe('');
});

it('renders GitHub flavoured markdown', function (): void {
    $html = Markdown::toHtml("# T\n\n| a | b |\n|---|---|\n| 1 | 2 |\n\n~~gone~~ and https://example.org/x\n\n- [x] done\n- [ ] todo\n");

    expect($html)->toContain('<h1>T</h1>')->toContain('<table>')->toContain('<del>gone</del>')
        ->toContain('href="https://example.org/x"')->toContain('type="checkbox"');
});

it('escapes raw html', function (string $input): void {
    $html = Markdown::toHtml($input);

    foreach (['<script', '<img', '<iframe', '<b onmouseover'] as $raw) {
        expect(str_contains($html, $raw))->toBeFalse();
    }
})->with([
    '<script>alert(1)</script>',
    '<img src=x onerror=alert(1)>',
    'text <iframe src="https://evil"></iframe>',
    '[x](https://e.org "<b onmouseover=alert(1)>t</b>")',
]);

it('drops unsafe link schemes', function (string $input): void {
    $html = Markdown::toHtml($input);

    foreach (['javascript:', 'data:text', 'vbscript:'] as $scheme) {
        expect(str_contains(strtolower($html), $scheme))->toBeFalse();
    }
})->with([
    '[x](javascript:alert(1))',
    '[x](JaVaScRiPt:alert(1))',
    '[x](data:text/html;base64,PHNjcmlwdD4=)',
    '[x](vbscript:msgbox)',
]);

it('renders images as links so nothing loads', function (): void {
    $html = Markdown::toHtml('![the alt](https://evil.example/pixel.png) and ![](https://evil.example/b.png)');

    expect(str_contains($html, '<img'))->toBeFalse();
    expect($html)->toContain('>the alt</a>')->toContain('href="https://evil.example/pixel.png"')
        ->toContain('>https://evil.example/b.png</a>');
});

it('marks every link', function (): void {
    $html = Markdown::toHtml('[a](https://example.org) <https://example.net> [rel](/local)');

    expect($html)->toContain('nofollow')->toContain('noopener')->toContain('noreferrer')
        ->and(substr_count($html, '<a '))->toBe(substr_count($html, 'rel="'));
});

it('is stable across calls', function (): void {
    expect(Markdown::toHtml('**a**'))->toBe(Markdown::toHtml('**a**'))->toBe('<p><strong>a</strong></p>');
});

it('survives deep nesting', function (): void {
    expect(Markdown::toHtml(str_repeat('> ', 200).'x'))->toContain('x');
});
