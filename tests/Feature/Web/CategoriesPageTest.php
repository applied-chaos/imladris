<?php

declare(strict_types=1);

use App\Categories\Category;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Web;

use function Pest\Laravel\get;

it('sends guests to login and refuses non-Admins', function (): void {
    get('/settings/categories')->assertRedirect('/login');
    Web::as(Principal::factory()->create(['username' => 'lead']))->get('/settings/categories')->assertForbidden();
});

it('shows every list to Admins, retired entries included', function (): void {
    $admin = Principal::factory()->admin()->create(['username' => 'admin']);
    $first = Category::query()->where('subject', 'event')->orderBy('name')->firstOrFail();
    $first->change(1, ['retired' => true], $admin);

    Web::as($admin)->get('/settings/categories')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Settings/Categories')
        ->has('settings.categories', Category::query()->count())
        ->where('settings.categories.0.name', $first->name)
        ->where('settings.categories.0.retired', true)
        ->where('settings.categories.0.kind', null));
});
