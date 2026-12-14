<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster;

use DateTimeImmutable;
use DateTimeInterface;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

use function is_int;
use function is_string;
use function preg_match;

/**
 * Casts ISO-8601 strings and timestamps to DateTimeImmutable instances
 *
 * Supports:
 * - DateTimeImmutable
 * - DateTimeInterface (returns DateTimeImmutable)
 * - ISO-8601 strings: a date ("2026-12-14") or a date and time with the "T"
 *   separator, optional seconds and fraction and an optional "Z" or offset
 *   ("2026-12-14T10:30:15.123+02:00")
 * - Timestamps (int)
 *
 * Relative formats ("now", "+1 day"), "@<timestamp>" strings, the empty
 * string and dates that PHP would roll over ("2026-02-30") are rejected.
 */
final readonly class DateTimeCaster implements CasterInterface
{
    private const string ISO_8601_PATTERN = '/^(\d{4}-\d{2}-\d{2})'
        . '(?:T(\d{2}:\d{2})(?:(:\d{2})(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/D';

    /**
     * @throws CastException
     */
    public static function castToDateTime(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (is_int($value)) {
            return (new DateTimeImmutable())->setTimestamp($value);
        }

        if (! is_string($value)) {
            throw CastException::invalidValue(
                'DateTimeImmutable',
                $value,
                'Expected string (ISO 8601) or timestamp',
            );
        }

        return self::parseIso8601($value);
    }

    /**
     * @throws CastException
     */
    public function cast(mixed $value, ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        if ($value === null && $type instanceof ReflectionNamedType && $type->allowsNull()) {
            return null;
        }

        // A DateTimeInterface parameter keeps the instance it is given
        if (
            $value instanceof DateTimeInterface
            && $type instanceof ReflectionNamedType
            && $type->getName() === DateTimeInterface::class
        ) {
            return $value;
        }

        return self::castToDateTime($value);
    }

    public function supports(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType) {
            return false;
        }

        $typeName = $type->getName();

        return $typeName === DateTimeImmutable::class
            || $typeName === DateTimeInterface::class;
    }

    /**
     * @throws CastException
     */
    private static function parseIso8601(string $value): DateTimeImmutable
    {
        if (preg_match(self::ISO_8601_PATTERN, $value, $matches) !== 1) {
            throw CastException::castFailed('DateTimeImmutable', $value);
        }

        try {
            $dateTime = new DateTimeImmutable($value);
        } catch (Throwable $e) {
            throw CastException::castFailed('DateTimeImmutable', $value, $e);
        }

        $errors = DateTimeImmutable::getLastErrors();

        // Values that PHP rolls over (2026-02-30, 24:00) do not round-trip
        $time = ($matches[2] ?? '') === '' ? null : $matches[2] . ($matches[3] ?? '');
        $timeFormat = ($matches[3] ?? '') === '' ? 'H:i' : 'H:i:s';

        if (
            ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $dateTime->format('Y-m-d') !== $matches[1]
            || ($time !== null && $dateTime->format($timeFormat) !== $time)
        ) {
            throw CastException::castFailed('DateTimeImmutable', $value);
        }

        return $dateTime;
    }
}
