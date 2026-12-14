<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster;

use DateTimeImmutable;
use DateTimeInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

use function array_key_exists;
use function class_exists;
use function enum_exists;
use function is_array;

/**
 * Casts arrays to nested DTO instances
 *
 * Enables nested DTO support by recursively mapping arrays to DTO constructors.
 *
 * Example:
 * ```php
 * final readonly class CreateOrderRequest
 * {
 *     public function __construct(
 *         public Address $shippingAddress,  // ← Nested DTO
 *     ) {}
 * }
 * ```
 */
final readonly class DtoCaster implements CasterInterface
{
    public function __construct(
        private ?CasterRegistry $registry = null,
    ) {
    }

    /**
     * @throws CastException
     */
    public function cast(mixed $value, ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            throw CastException::unsupportedType('Non-named DTO type');
        }

        $dtoClass = $type->getName();

        // Already a DTO instance
        if ($value instanceof $dtoClass) {
            return $value;
        }

        // Null handling
        if ($value === null && $type->allowsNull()) {
            return null;
        }

        // Cast from array
        if (is_array($value)) {
            if (! class_exists($dtoClass)) {
                throw CastException::unsupportedType($dtoClass);
            }

            try {
                return $this->instantiateDto($dtoClass, $value);
            } catch (CastException $e) {
                throw $e;
            } catch (Throwable $e) {
                throw CastException::castFailed($dtoClass, $value, $e);
            }
        }

        throw CastException::invalidValue(
            $dtoClass,
            $value,
            'Expected array for nested DTO',
        );
    }

    public function supports(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            return false;
        }

        $typeName = $type->getName();

        // Check if it's a class (not built-in type)
        if (! class_exists($typeName)) {
            return false;
        }

        // Check if it has a constructor (DTOs should have constructors)
        try {
            $reflection = new ReflectionClass($typeName);
            return $reflection->getConstructor() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Instantiate nested DTO from array data
     *
     * The DTO is built with "new" from this strict_types file, so values reach
     * its constructor without weak coercion (true does not become 1). Built-in
     * PHP classes and classes extending one are refused.
     *
     * @param class-string $dtoClass
     * @param array<mixed> $data
     * @throws CastException
     * @throws \ReflectionException
     */
    public function instantiateDto(string $dtoClass, array $data): object
    {
        $reflection = new ReflectionClass($dtoClass);

        // Built-in classes (DateTime, ArrayObject, SplFileObject, ...) and
        // userland classes extending them are not DTOs: building them from
        // client arrays would let a client choose the built-in constructor's
        // arguments, e.g. {"datetime": "+1 day"}
        for ($class = $reflection; $class !== false; $class = $class->getParentClass()) {
            if ($class->isInternal()) {
                throw CastException::unsupportedType($dtoClass);
            }
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            throw CastException::invalidValue(
                $dtoClass,
                $data,
                'DTO must have a constructor',
            );
        }

        $args = [];

        foreach ($constructor->getParameters() as $param) {
            $paramName = $param->getName();

            if (! array_key_exists($paramName, $data)) {
                if ($param->isDefaultValueAvailable()) {
                    $args[] = $param->getDefaultValue();
                    continue;
                }

                if ($param->allowsNull()) {
                    $args[] = null;
                    continue;
                }

                throw CastException::forParameter(
                    $paramName,
                    CastException::invalidValue($dtoClass, $data, 'Missing required parameter'),
                );
            }

            // Recursively cast nested parameters
            try {
                $args[] = $this->castParameter($data[$paramName], $param);
            } catch (CastException $e) {
                throw CastException::forParameter($paramName, $e);
            }
        }

        return new $dtoClass(...$args);
    }

    /**
     * Cast parameter value using the registry if available, otherwise with the
     * same strict casts the registry casters use
     *
     * @throws CastException
     * @throws \ReflectionException
     */
    private function castParameter(mixed $value, ReflectionParameter $param): mixed
    {
        $caster = $this->registry?->resolve($param);

        // Avoid infinite recursion - nested DTOs are handled below
        if ($caster !== null && ! $caster instanceof self) {
            return $caster->cast($value, $param);
        }

        $type = $param->getType();

        // Untyped, union and intersection parameters get the value as-is; the
        // strict "new" in instantiateDto() rejects a value the type does not allow
        if (! $type instanceof ReflectionNamedType) {
            return $value;
        }

        if ($value === null && $type->allowsNull()) {
            return null;
        }

        $typeName = $type->getName();

        if ($typeName === 'array') {
            return $this->castArray($value, $param);
        }

        if ($type->isBuiltin()) {
            return ScalarCaster::castToType($value, $typeName);
        }

        return $this->castObject($value, $typeName);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    private function castArray(mixed $value, ReflectionParameter $param): mixed
    {
        // Collections declared in the docblock (array<ItemDto>, list<int>) get their items checked
        $collectionCaster = new CollectionCaster(null, $this);

        if ($collectionCaster->supports($param)) {
            return $collectionCaster->cast($value, $param);
        }

        if (! is_array($value)) {
            throw CastException::invalidValue('array', $value, 'Value is not an array');
        }

        return $value;
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    private function castObject(mixed $value, string $typeName): mixed
    {
        if ($value instanceof $typeName) {
            return $value;
        }

        if (enum_exists($typeName)) {
            return EnumCaster::castToEnum($value, $typeName);
        }

        if ($typeName === DateTimeImmutable::class || $typeName === DateTimeInterface::class) {
            return DateTimeCaster::castToDateTime($value);
        }

        if ($typeName === UuidInterface::class || $typeName === Uuid::class) {
            return UuidCaster::castToUuid($value);
        }

        if (class_exists($typeName) && is_array($value)) {
            return $this->instantiateDto($typeName, $value);
        }

        throw CastException::invalidValue($typeName, $value, 'Value does not match the declared type');
    }
}
