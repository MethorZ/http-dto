<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster;

use BackedEnum;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

use function enum_exists;
use function is_int;
use function is_string;
use function is_subclass_of;

/**
 * Casts values to PHP 8.1+ backed enums
 *
 * Supports:
 * - Backed enums (string or int)
 * - Enum instances (pass through)
 */
final readonly class EnumCaster implements CasterInterface
{
    /**
     * Cast a value to a case of a backed enum
     *
     * An int-backed enum takes ints and integer strings ("2", as a query string
     * delivers it), checked by ScalarCaster::castToInt(). A string-backed enum
     * takes strings and ints. A case of the enum is returned as-is. Everything
     * else, a value that is no case, a case of another enum and a unit enum
     * throw a CastException.
     *
     * @param class-string $enumClass
     * @throws CastException
     */
    public static function castToEnum(mixed $value, string $enumClass): BackedEnum
    {
        if (! is_subclass_of($enumClass, BackedEnum::class)) {
            throw CastException::unsupportedType($enumClass);
        }

        if ($value instanceof $enumClass) {
            return $value;
        }

        $cases = $enumClass::cases();

        if ($cases === []) {
            throw CastException::invalidValue($enumClass, $value, 'The enum has no cases');
        }

        $backingValue = is_int($cases[0]->value)
            ? self::intBackingValue($value, $enumClass)
            : self::stringBackingValue($value, $enumClass);

        $case = $enumClass::tryFrom($backingValue);

        if ($case === null) {
            throw CastException::invalidValue($enumClass, $value, 'Value is not a case of the enum');
        }

        return $case;
    }

    public function cast(mixed $value, ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            throw CastException::unsupportedType('Non-named enum type');
        }

        if ($value === null && $type->allowsNull()) {
            return null;
        }

        $enumClass = $type->getName();

        if (! enum_exists($enumClass)) {
            throw CastException::unsupportedType($enumClass);
        }

        return self::castToEnum($value, $enumClass);
    }

    public function supports(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            return false;
        }

        $typeName = $type->getName();

        // Check if the type is an enum
        if (! enum_exists($typeName)) {
            return false;
        }

        // Check if it's a backed enum
        try {
            $reflection = new ReflectionEnum($typeName);
            return $reflection->isBacked();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @throws CastException
     */
    private static function intBackingValue(mixed $value, string $enumClass): int
    {
        if (! is_int($value) && ! is_string($value)) {
            throw CastException::invalidValue($enumClass, $value, 'Expected an int or integer string');
        }

        return ScalarCaster::castToInt($value);
    }

    /**
     * @throws CastException
     */
    private static function stringBackingValue(mixed $value, string $enumClass): string
    {
        if (! is_int($value) && ! is_string($value)) {
            throw CastException::invalidValue($enumClass, $value, 'Expected a string');
        }

        return (string) $value;
    }
}
