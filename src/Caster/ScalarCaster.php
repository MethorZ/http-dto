<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster;

use ReflectionNamedType;
use ReflectionParameter;

use function filter_var;
use function floor;
use function in_array;
use function is_bool;
use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function ltrim;
use function preg_match;
use function strtolower;
use function trim;

use const FILTER_VALIDATE_INT;
use const PHP_INT_MAX;
use const PHP_INT_MIN;

/**
 * Casts scalar types: string, int, float, bool
 *
 * This is the default caster that handles basic PHP scalar types. Every cast
 * is strict: it converts the forms a query string or form body produces
 * ("1", "0", "true", "false", numeric strings) and throws a CastException for
 * every other value instead of passing it on or converting it lossily.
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
     * DTO is built with `new $dtoClass(...)` under strict_types, so a wrong
     * type is only caught for constructor parameters, and items of an
     * array<int> collection get no type check at all.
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

    /**
     * Cast a value to string
     *
     * Accepts strings and ints ("42" from 42). Throws for null, bool, float,
     * arrays and objects: (string) would turn false into "", true into "1",
     * floats into a locale-independent but lossy text and arrays into an error.
     *
     * @throws CastException
     */
    public static function castToString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        throw CastException::invalidValue('string', $value, 'Value is not a string');
    }

    /**
     * Cast a value to a finite float
     *
     * Accepts ints, finite floats and numeric strings ("12.34", "1e3", " 3 ")
     * whose value is finite. Throws for INF, NAN, strings that overflow to
     * INF ("1e999"), null, bool, empty and non-numeric strings, arrays and objects.
     *
     * @throws CastException
     */
    public static function castToFloat(mixed $value): float
    {
        if (is_int($value)) {
            return (float) $value;
        }

        if (! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            throw CastException::invalidValue('float', $value, 'Value is not a number');
        }

        $float = (float) $value;

        if (! is_finite($float)) {
            throw CastException::invalidValue('float', $value, 'Value is not a finite number');
        }

        return $float;
    }

    /**
     * Cast a value to bool
     *
     * Accepts bool, the ints 0 and 1 and the strings "1", "0", "true" and
     * "false" (case-insensitive). Throws for everything else, including null,
     * "", "yes", "no", other numbers and arrays: (bool) would turn "false" and
     * any non-empty array into true.
     *
     * @throws CastException
     */
    public static function castToBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === 0) {
            return $value === 1;
        }

        if (is_string($value)) {
            $normalised = strtolower($value);

            if (in_array($normalised, ['1', 'true'], true)) {
                return true;
            }

            if (in_array($normalised, ['0', 'false'], true)) {
                return false;
            }
        }

        throw CastException::invalidValue('bool', $value, 'Value is not a boolean');
    }

    /**
     * Cast a value to a scalar type name: string, int, float, bool or mixed
     *
     * Callers handle null for a nullable type before calling this method.
     *
     * @throws CastException
     */
    public static function castToType(mixed $value, string $typeName): mixed
    {
        return match ($typeName) {
            'string' => self::castToString($value),
            'int' => self::castToInt($value),
            'float' => self::castToFloat($value),
            'bool' => self::castToBool($value),
            'mixed' => $value,
            default => throw CastException::unsupportedType($typeName),
        };
    }

    /**
     * @throws CastException
     */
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

        return self::castToType($value, $typeName);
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
