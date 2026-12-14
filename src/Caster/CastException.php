<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster;

use RuntimeException;
use Throwable;

use function sprintf;
use function str_starts_with;

/**
 * Exception thrown when type casting fails
 */
final class CastException extends RuntimeException
{
    /**
     * Path of the parameter that failed, e.g. "items[2].size"; null when unknown
     */
    private ?string $parameterPath = null;

    /**
     * Message of the original failure, without the parameter path
     */
    private string $reason = '';

    /**
     * Path of the parameter that failed, e.g. "items[2].size"; null when no parameter is named
     */
    public function getParameterPath(): ?string
    {
        return $this->parameterPath;
    }

    /**
     * Name the parameter whose value failed to cast
     *
     * The segment is a parameter name ("size") or a collection key ("[2]").
     * When $previous already names a parameter (a failure inside a nested DTO
     * or collection item), the segment is prepended to its path, so the outer
     * call produces e.g. 'Cannot cast parameter "$items[2].size": <reason>'.
     * $previous stays the previous exception.
     *
     * @internal Used by RequestDtoMapper and the nested casters
     */
    public static function forParameter(string $segment, self $previous): self
    {
        $path = $previous->parameterPath === null
            ? $segment
            : $segment . (str_starts_with($previous->parameterPath, '[') ? '' : '.') . $previous->parameterPath;
        $reason = $previous->parameterPath === null ? $previous->getMessage() : $previous->reason;

        $exception = new self(sprintf('Cannot cast parameter "$%s": %s', $path, $reason), 0, $previous);
        $exception->parameterPath = $path;
        $exception->reason = $reason;

        return $exception;
    }

    /**
     * A $previous CastException that already names a parameter keeps its
     * message and parameter path, so wrapping a nested failure does not lose
     * which parameter failed
     */
    public static function castFailed(string $type, mixed $value, ?Throwable $previous = null): self
    {
        if ($previous instanceof self && $previous->parameterPath !== null) {
            $exception = new self($previous->getMessage(), 0, $previous);
            $exception->parameterPath = $previous->parameterPath;
            $exception->reason = $previous->reason;

            return $exception;
        }

        $valueType = get_debug_type($value);
        $message = sprintf(
            'Failed to cast value of type "%s" to "%s"',
            $valueType,
            $type,
        );

        return new self($message, 0, $previous);
    }

    public static function invalidValue(string $type, mixed $value, string $reason): self
    {
        $valueType = get_debug_type($value);
        $message = sprintf(
            'Cannot cast value of type "%s" to "%s": %s',
            $valueType,
            $type,
            $reason,
        );

        return new self($message);
    }

    public static function unsupportedType(string $type): self
    {
        return new self(sprintf('Unsupported cast type: %s', $type));
    }
}
