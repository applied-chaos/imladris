<?php

declare(strict_types=1);

use App\Assertions\AssertionSchemas;
use App\Assertions\AssertionType;
use App\Estate\StateDimension;
use App\Estate\StateValue;
use App\Incidents\Role;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Stated;

it('records a State Assertion for every dimension and value the dimension allows', function (string $dimension, string $value): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $host = Asserted::host();

    $response = $api->post(Asserted::path($incident), Stated::body($host, $dimension, $value))->assertCreated();

    expect($response->json('revision.type'))->toBe('entity_state')
        ->and($response->json('revision.details'))->toEqual(['dimension' => $dimension, 'value' => $value])
        ->and($response->json('revision.subject.reference'))->toBe($host->reference);
})->with(function (): Generator {
    foreach (StateDimension::cases() as $dimension) {
        foreach ($dimension->values() as $value) {
            yield "{$dimension->value} {$value->value}" => [$dimension->value, $value->value];
        }
    }
});

it('refuses a value that belongs to another dimension, unknown, or a missing part', function (array $details, string $pointer): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $host = Asserted::host();

    $response = $api->post(Asserted::path($incident), Stated::body($host, 'compromise', 'suspected', ['details' => $details]))->assertUnprocessable();

    expect(array_keys(Json::row($response, 'errors')))->toContain($pointer);
})->with([
    'value of another dimension' => [['dimension' => 'compromise', 'value' => 'contained'], '/details/value'],
    'unknown is derived, never written' => [['dimension' => 'compromise', 'value' => 'unknown'], '/details/value'],
    'unknown dimension' => [['dimension' => 'exposure', 'value' => 'suspected'], '/details/dimension'],
    'no value' => [['dimension' => 'coverage'], '/details/value'],
    'no dimension' => [['value' => 'suspected'], '/details/dimension'],
    'extra field' => [['dimension' => 'compromise', 'value' => 'suspected', 'note' => 'x'], '/details'],
]);

it('needs a subject Entity and forbids an object', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $host = Asserted::host();

    $noSubject = $api->post(Asserted::path($incident), Stated::body($host, 'coverage', 'in_progress', ['subject' => null]))->assertUnprocessable();
    $object = $api->post(Asserted::path($incident), Stated::body($host, 'coverage', 'in_progress', ['object' => ['kind' => 'entity', 'id' => $host->reference]]))->assertUnprocessable();

    expect(array_keys(Json::row($noSubject, 'errors')))->toContain('/subject')
        ->and(array_keys(Json::row($object, 'errors')))->toContain('/object');
});

it('keeps the vendored schema and the dimension tables in step', function (): void {
    /** @var array{allOf: list<array{if: array{properties: array{dimension: array{const: string}}}, then: array{properties: array{value: array{enum: list<string>}}}}>} $document */
    $document = json_decode((string) file_get_contents(AssertionSchemas::directory().'/entity_state/1.json'), true, 512, JSON_THROW_ON_ERROR);
    $allowed = [];
    foreach ($document['allOf'] as $branch) {
        $allowed[$branch['if']['properties']['dimension']['const']] = $branch['then']['properties']['value']['enum'];
    }
    $expected = [];
    foreach (StateDimension::cases() as $dimension) {
        $expected[$dimension->value] = array_map(static fn (StateValue $v): string => $v->value, $dimension->values());
    }

    expect(AssertionType::from('entity_state')->value)->toBe('entity_state')
        ->and($allowed)->toEqual($expected)
        ->and(StateValue::Unknown->value)->toBe('unknown')
        ->and(array_filter(StateDimension::cases(), static fn (StateDimension $d): bool => in_array(StateValue::Unknown, $d->values(), true)))->toBe([]);
});
