<?php

declare(strict_types=1);

use App\Models\Principal;
use Illuminate\Support\Facades\Route;
use Tests\Support\Web;

use function Pest\Laravel\get;

it('sends a guest from the home page to the login page', function (): void {
    get('/')->assertRedirect('/login');
});

it('sends a signed-in person from the login page to the Incident list', function (): void {
    Web::as(Principal::factory()->create())->get('/login')->assertRedirect('/incidents');
});

it('brands the login page', function (): void {
    get('/login')->assertOk()
        ->assertSee('<link rel="icon" href="/favicon.svg"', false)
        ->assertSee('class="standalone-card"', false)
        ->assertSee('Sign in to imladris');
});

it('brands error pages with a title and a way back', function (int $status, string $title): void {
    config(['app.debug' => false]);
    Route::get('/_test/status', static fn () => abort($status));

    get('/_test/status')->assertStatus($status)
        ->assertSee('class="standalone-card"', false)
        ->assertSee((string) $status)
        ->assertSee($title)
        ->assertSee('href="/"', false);
})->with([
    [401, 'Sign in required'],
    [403, 'Not allowed'],
    [404, 'Page not found'],
    [419, 'Page expired'],
    [429, 'Too many requests'],
    [500, 'Something went wrong'],
    [503, 'Temporarily unavailable'],
]);

it('brands an unexpected server error without leaking its message', function (): void {
    config(['app.debug' => false]);
    Route::get('/_test/boom', static fn () => throw new RuntimeException('secret detail'));

    get('/_test/boom')->assertStatus(500)
        ->assertSee('Something went wrong')
        ->assertDontSee('secret detail');
});

it('brands an unknown route', function (): void {
    get('/no-such-page')->assertNotFound()->assertSee('Page not found')->assertSee('class="standalone-card"', false);
});

it('turns an error in an Inertia visit into a full page load of the branded page', function (): void {
    config(['app.debug' => false]);
    Route::get('/_test/missing', static fn () => abort(404));

    get('/_test/missing', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/_test/missing'));
});

it('keeps JSON errors for the API', function (): void {
    get('/api/no-such-route', ['Accept' => 'application/json'])->assertNotFound()->assertJsonStructure(['message']);
});
