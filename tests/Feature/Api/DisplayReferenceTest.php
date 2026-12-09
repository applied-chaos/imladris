<?php

declare(strict_types=1);

use App\References\Reference;
use App\References\ReferenceType;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Widget;

use function Pest\Laravel\getJson;

beforeEach(function (): void {
    Widget::createTable();
});

it('gives a new record a UUIDv7 key and the next display reference', function (): void {
    $first = Widget::query()->create(['name' => 'a']);
    $second = Widget::query()->create(['name' => 'b']);

    expect(Str::isUuid($first->id))->toBeTrue()
        ->and(substr($first->id, 14, 1))->toBe('7')
        ->and($first->reference)->toBe('INC-1')
        ->and($second->reference)->toBe('INC-2');
});

it('finds a record by UUID or reference, and by no other type or number', function (): void {
    $widget = Widget::query()->create(['name' => 'a']);

    expect(Widget::findByIdOrReference($widget->id)?->is($widget))->toBeTrue()
        ->and(Widget::findByIdOrReference('INC-1')?->is($widget))->toBeTrue()
        ->and(Widget::findByIdOrReference('inc-1')?->is($widget))->toBeTrue()
        ->and(Widget::findByIdOrReference('EVD-1'))->toBeNull()
        ->and(Widget::findByIdOrReference('INC-2'))->toBeNull()
        ->and(Widget::findByIdOrReference('INC-01'))->toBeNull()
        ->and(Widget::findByIdOrReference('nonsense'))->toBeNull();
});

it('binds a route parameter from either form', function (): void {
    $widget = Widget::query()->create(['name' => 'a']);
    Route::middleware('api')->get('/api/v1/_probe/widgets/{widget}', fn (Widget $widget) => ['name' => $widget->name, 'reference' => $widget->reference]);

    getJson("/api/v1/_probe/widgets/{$widget->id}")->assertOk()->assertJson(['reference' => 'INC-1']);
    getJson('/api/v1/_probe/widgets/INC-1')->assertOk()->assertJson(['name' => 'a']);
    getJson('/api/v1/_probe/widgets/INC-9')->assertNotFound()->assertJsonPath('code', 'not_found');
});

it('parses and prints references', function (): void {
    expect(Reference::parse(' obs-128 '))->toEqual(new Reference(ReferenceType::Observation, 128))
        ->and((string) Reference::parse('AST-7'))->toBe('AST-7')
        ->and(Reference::parse('XYZ-1'))->toBeNull()
        ->and(Reference::parse('INC-0'))->toBeNull();
});
