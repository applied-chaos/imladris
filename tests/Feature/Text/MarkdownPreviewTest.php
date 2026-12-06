<?php

declare(strict_types=1);

use Tests\Support\ObservationScene;

use function Pest\Laravel\postJson;

it('renders markdown for any signed-in principal', function (): void {
    $s = ObservationScene::make();

    $s->viewer->post('/api/markdown/preview', ['text' => "**bold** <script>x</script>\n\n![i](https://e.org/p.png)"])->assertOk()
        ->assertJsonPath('html', fn (string $html): bool => str_contains($html, '<strong>bold</strong>') && ! str_contains($html, '<script') && ! str_contains($html, '<img'));
    $s->viewer->post('/api/markdown/preview', ['text' => ''])->assertOk()->assertJsonPath('html', '');
    $s->viewer->post('/api/markdown/preview', ['text' => str_repeat('a', 20001)])->assertUnprocessable();
});

it('refuses anonymous callers', function (): void {
    postJson('/api/markdown/preview', ['text' => 'x'])->assertUnauthorized();
});
