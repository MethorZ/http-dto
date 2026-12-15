<?php

declare(strict_types=1);

namespace MethorZ\Dto\Exception;

use JsonException;
use MethorZ\Dto\Caster\CastException;
use RuntimeException;
use Throwable;
use TypeError;

use function sprintf;
use function strlen;
use function substr;

/**
 * Thrown when a request cannot be mapped to a DTO
 *
 * Messages of exceptions built by the request-facing factories
 * (instantiationFailed, missingRequiredParameter, malformedJson,
 * nonFiniteNumber, unvalidatableValue) name at most
 * a parameter: never the DTO class, a file path or the text of the underlying
 * error, which stays available through getPrevious(). getClientMessage()
 * returns text that is safe to send to a client for every MappingException;
 * exceptions created elsewhere (developer errors such as a missing class or
 * constructor) fall back to a generic text.
 */
final class MappingException extends RuntimeException
{
    public const string GENERIC_CLIENT_MESSAGE = 'The request could not be mapped to the expected input';

    /**
     * Longest parameter path that a client message names; longer paths are cut
     */
    private const int MAX_CLIENT_PATH_LENGTH = 100;

    private ?string $parameterPath = null;

    private ?string $dtoClass = null;

    private bool $clientSafe = false;

    public static function classNotFound(string $className, Throwable $previous): self
    {
        $exception = new self(
            sprintf('DTO class "%s" not found or cannot be reflected', $className),
            0,
            $previous,
        );
        $exception->dtoClass = $className;

        return $exception;
    }

    public static function noConstructor(string $className): self
    {
        $exception = new self(
            sprintf('DTO class "%s" has no constructor', $className),
        );
        $exception->dtoClass = $className;

        return $exception;
    }

    /**
     * A cast failure names the parameter; every other failure (a TypeError from
     * the constructor, an exception it throws) gets the generic message
     */
    public static function instantiationFailed(string $className, Throwable $previous): self
    {
        $parameterPath = $previous instanceof CastException ? $previous->getParameterPath() : null;
        $message = $parameterPath === null
            ? self::GENERIC_CLIENT_MESSAGE
            : sprintf('Invalid value for parameter "$%s"', self::boundedPath($parameterPath));

        $exception = new self($message, 0, $previous);
        $exception->parameterPath = $parameterPath;
        $exception->dtoClass = $className;
        $exception->clientSafe = true;

        return $exception;
    }

    private static function boundedPath(string $path): string
    {
        return strlen($path) > self::MAX_CLIENT_PATH_LENGTH
            ? substr($path, 0, self::MAX_CLIENT_PATH_LENGTH) . '...'
            : $path;
    }

    public static function missingRequiredParameter(string $className, string $parameterName): self
    {
        $exception = new self(
            sprintf('Required parameter "%s" is missing from request', $parameterName),
        );
        $exception->parameterPath = $parameterName;
        $exception->dtoClass = $className;
        $exception->clientSafe = true;

        return $exception;
    }

    public static function malformedJson(JsonException $previous): self
    {
        $exception = new self('Request body is not valid JSON', 0, $previous);
        $exception->clientSafe = true;

        return $exception;
    }

    /**
     * A JSON or parsed body number that does not fit a float (e.g. 1e400 becomes INF)
     */
    public static function nonFiniteNumber(): self
    {
        $exception = new self('Request body contains a number that is out of range');
        $exception->clientSafe = true;

        return $exception;
    }

    /**
     * A constraint could not handle the value's type (e.g. a string normalizer
     * given an array): the client sent a type the DTO did not expect
     */
    public static function unvalidatableValue(string $className, TypeError $previous): self
    {
        $exception = new self(self::GENERIC_CLIENT_MESSAGE, 0, $previous);
        $exception->dtoClass = $className;
        $exception->clientSafe = true;

        return $exception;
    }

    /**
     * Text that is safe to show a client: the message when a request-facing
     * factory built it, otherwise a generic text
     */
    public function getClientMessage(): string
    {
        return $this->clientSafe ? $this->getMessage() : self::GENERIC_CLIENT_MESSAGE;
    }

    /**
     * Path of the parameter that failed, e.g. "items[2].size"; null when no parameter is named
     */
    public function getParameterPath(): ?string
    {
        return $this->parameterPath;
    }

    /**
     * The DTO class that was being mapped, for logging; null when unknown
     */
    public function getDtoClass(): ?string
    {
        return $this->dtoClass;
    }
}
