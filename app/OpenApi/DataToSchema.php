<?php

declare(strict_types=1);

namespace App\OpenApi;

use Dedoc\Scramble\Extensions\TypeToSchemaExtension;
use Dedoc\Scramble\Support\Generator\ClassBasedReference;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Types as OpenApi;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use Spatie\LaravelData\Data;

/**
 * Documents spatie/laravel-data objects, which the free Scramble cannot read.
 * Handles scalar, enum and nested Data constructor properties; extend it when a Data object needs more.
 */
final class DataToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && is_subclass_of($type->name, Data::class);
    }

    /** @param ObjectType $type */
    public function toSchema(Type $type): OpenApi\Type
    {
        /** @var class-string<Data> $class */
        $class = $type->name;
        $constructor = (new ReflectionClass($class))->getConstructor();
        $schema = new OpenApi\ObjectType;
        $required = [];

        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            $propertyType = $parameter->getType();
            if (! $propertyType instanceof ReflectionNamedType) {
                throw new LogicException("{$class}::\${$parameter->getName()} needs a single named type to be documented.");
            }

            $property = $propertyType->isBuiltin()
                ? $this->scalar($propertyType->getName())
                : $this->openApiTransformer->transform(new ObjectType($propertyType->getName()));
            $schema->addProperty($parameter->getName(), $property);

            if (! $parameter->isOptional()) {
                $required[] = $parameter->getName();
            }
        }

        $schema->setRequired($required);

        return $schema;
    }

    public function reference(ObjectType $type): Reference
    {
        return ClassBasedReference::create('schemas', $type->name, $this->components);
    }

    private function scalar(string $builtin): OpenApi\Type
    {
        return match ($builtin) {
            'string' => new OpenApi\StringType,
            'int' => new OpenApi\IntegerType,
            'float' => new OpenApi\NumberType,
            'bool' => new OpenApi\BooleanType,
            default => throw new LogicException("Cannot document builtin type {$builtin}."),
        };
    }
}
