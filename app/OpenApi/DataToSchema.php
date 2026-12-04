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
                $propertyType->getName() === 'array' => $this->array($parameter),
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

    /** An array is a list of strings (#[StringList]), a list of the Data class named by #[DataCollectionOf], else a free-form object. */
    private function array(ReflectionParameter $parameter): OpenApi\Type
    {
        if ($parameter->getAttributes(StringList::class) !== []) {
            $strings = new OpenApi\ArrayType;
            $strings->setItems(new OpenApi\StringType);

            return $strings;
        }

        $of = $parameter->getAttributes(DataCollectionOf::class)[0] ?? null;
        if ($of === null) {
            return new OpenApi\ObjectType;
        }

        $array = new OpenApi\ArrayType;
        $array->setItems($this->openApiTransformer->transform(new ObjectType($this->collectionClass($of))));

        return $array;
    }

    /**
     * Read from the arguments: newInstance() refuses a promoted property's attribute when reflected from its parameter.
     *
     * @param  \ReflectionAttribute<DataCollectionOf>  $of
     */
    private function collectionClass(\ReflectionAttribute $of): string
    {
        $class = $of->getArguments()[0] ?? $of->getArguments()['class'] ?? null;
        assert(is_string($class));

        return $class;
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
