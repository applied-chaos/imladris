<?php

declare(strict_types=1);

namespace App\OpenApi;

use Dedoc\Scramble\Extensions\TypeToSchemaExtension;
use Dedoc\Scramble\Support\Generator\ClassBasedReference;
use Dedoc\Scramble\Support\Generator\Combined\AnyOf;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Types as OpenApi;
use Dedoc\Scramble\Support\Generator\Types\NullType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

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

            $property = match (true) {
                $propertyType->getName() === 'array' => $this->array($class, $parameter),
                $propertyType->isBuiltin() => $this->scalar($propertyType->getName()),
                default => $this->openApiTransformer->transform(new ObjectType($propertyType->getName())),
            };
            if ($propertyType->allowsNull()) {
                $property = (new AnyOf)->setItems([$property, new NullType]);
            }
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

    /** An array is a list of strings (#[StringList]), of enum cases (#[EnumList]), of the Data class named by #[DataCollectionOf], else a free-form object. */
    /** @param class-string<Data> $class */
    private function array(string $class, ReflectionParameter $parameter): OpenApi\Type
    {
        if ($parameter->getAttributes(StringList::class) !== []) {
            $strings = new OpenApi\ArrayType;
            $strings->setItems(new OpenApi\StringType);

            return $strings;
        }

        $enums = (new ReflectionProperty($class, $parameter->getName()))->getAttributes(EnumList::class)[0] ?? null;
        if ($enums !== null) {
            $list = new OpenApi\ArrayType;
            $list->setItems($this->openApiTransformer->transform(new ObjectType($enums->newInstance()->enum)));

            return $list;
        }

        // A promoted parameter's attribute only instantiates through the property, which is the target it allows.
        $of = (new ReflectionProperty($class, $parameter->getName()))->getAttributes(DataCollectionOf::class)[0] ?? null;
        if ($of === null) {
            return new OpenApi\ObjectType;
        }

        $array = new OpenApi\ArrayType;
        $array->setItems($this->openApiTransformer->transform(new ObjectType($of->newInstance()->class)));

        return $array;
    }

    private function scalar(string $builtin): OpenApi\Type
    {
        return match ($builtin) {
            'string' => new OpenApi\StringType,
            'int' => new OpenApi\IntegerType,
            'float' => new OpenApi\NumberType,
            'bool' => new OpenApi\BooleanType,
            'object' => new OpenApi\ObjectType,
            default => throw new LogicException("Cannot document builtin type {$builtin}."),
        };
    }
}
