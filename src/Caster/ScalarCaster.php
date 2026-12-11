<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster;

use ReflectionNamedType;
use ReflectionParameter;

use function filter_var;
use function floor;
use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function ltrim;
use function preg_match;
use function trim;

use const FILTER_VALIDATE_INT;
use const PHP_INT_MAX;
use const PHP_INT_MIN;

/**
 * Casts scalar types: string, int, float, bool, array
 *
 * This is the default caster that handles basic PHP scalar types.
 */
final readonly class ScalarCaster implements CasterInterface
{
    /**
     * Whitespace that is_numeric() accepts around a numeric string
     */
    private const string NUMERIC_WHITESPACE = " \t\n\r\v\f";

    /**
     * Cast a value to int without losing information
     *
     * Converts only values that represent an integer exactly:
     * - int: returned as-is
     * - float: only when finite, whole and within the int range (2.0 -> 2)
     * - string: optional surrounding whitespace, an optional "+" or "-" sign and
     *   decimal digits (leading zeros allowed), within the int range ("007" -> 7)
     *
     * Every other value throws a CastException instead of being converted or
     * passed on: numeric values that are not exact integers ("1.5", "2.0",
     * "1e3", 2.5, values beyond PHP_INT_MAX/PHP_INT_MIN, INF, NAN), null, bool,
     * non-numeric strings, arrays and objects. Passing them on is not safe: the
     * DTO is built through ReflectionClass::newInstanceArgs(), which coerces in
     * weak mode (true -> 1), and items of an array<int> collection get no type
     * check at all.
     *
     * Callers handle a nullable parameter before calling this method: null for
     * ?int or int|null stays null.
     *
     * @throws CastException
     */
    public static function castToInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (! is_numeric($value)) {
            throw CastException::invalidValue('int', $value, 'Value is not an integer');
        }

        $int = is_float($value) ? self::wholeFloatToInt($value) : self::integerStringToInt($value);

        if ($int === null) {
            throw CastException::invalidValue('int', $value, 'Value is not an exact integer');
        }

        return $int;
    }

    public function cast(mixed $value, ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();

        // No type hint or union/intersection type - return as-is
        if ($type === null || ! $type instanceof ReflectionNamedType) {
            return $value;
        }

        $typeName = $type->getName();

        // Null handling
        if ($value === null && $type->allowsNull()) {
            return null;
        }

        // Cast to appropriate scalar type
        return $this->castToScalarType($value, $typeName);
    }

    public function supports(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            return false;
        }

        $typeName = $type->getName();

        // Note: 'array' removed - arrays should be handled by CollectionCaster
        return in_array($typeName, ['string', 'int', 'float', 'bool', 'mixed'], true);
    }

    /**
     * Cast value to the specified scalar type
     *
     * @throws CastException
     */
    private function castToScalarType(mixed $value, string $typeName): mixed
    {
        return match ($typeName) {
            'string' => $this->toScalarString($value),
            'int' => $this->toInt($value),
            'float' => $this->toFloat($value),
            'bool' => (bool) $value,
            'mixed' => $value,
            default => $value,
        };
    }

    /**
     * Cast value to string if possible
     */
    private function toScalarString(mixed $value): mixed
    {
        return is_scalar($value) || $value === null ? (string) $value : $value;
    }

    /**
     * Cast value to int if it represents an integer exactly
     *
     * @throws CastException
     */
    private function toInt(mixed $value): int
    {
        return self::castToInt($value);
    }

    /**
     * Cast value to float if possible
     */
    private function toFloat(mixed $value): mixed
    {
        return is_numeric($value) || $value === null ? (float) $value : $value;
    }

    private static function wholeFloatToInt(float $value): ?int
    {
        // (float) PHP_INT_MAX rounds up to 2^63, which is itself out of range
        if (
            ! is_finite($value)
            || floor($value) !== $value
            || $value < (float) PHP_INT_MIN
            || $value >= (float) PHP_INT_MAX
        ) {
            return null;
        }

        return (int) $value;
    }

    private static function integerStringToInt(string $value): ?int
    {
        $trimmed = trim($value, self::NUMERIC_WHITESPACE);

        if (preg_match('/^([+-]?)(\d+)$/D', $trimmed, $matches) !== 1) {
            return null;
        }

        // FILTER_VALIDATE_INT rejects leading zeros, so normalise them away first;
        // it returns false on overflow instead of saturating like (int) does
        $digits = ltrim($matches[2], '0');
        $int = filter_var($matches[1] . ($digits === '' ? '0' : $digits), FILTER_VALIDATE_INT);

        return $int === false ? null : $int;
    }
}
