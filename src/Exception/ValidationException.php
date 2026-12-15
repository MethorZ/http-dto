<?php

declare(strict_types=1);

namespace MethorZ\Dto\Exception;

use RuntimeException;

/**
 * Framework-agnostic validation exception
 *
 * Thrown when DTO validation fails. Contains an array of validation errors
 * where keys are property paths and values are the error messages of that property:
 * a list of messages (SymfonyValidatorAdapter reports every violation) or a single message.
 */
final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, string|list<string>> $errors
     */
    public function __construct(
        string $message,
        private readonly array $errors,
    ) {
        parent::__construct($message);
    }

    /**
     * Create validation exception from errors array
     *
     * @param array<string, string|list<string>> $errors Map of property path => error message(s)
     */
    public static function fromErrors(array $errors, string $message = 'DTO validation failed'): self
    {
        return new self($message, $errors);
    }

    /**
     * Get validation errors
     *
     * @return array<string, string|list<string>> Map of property path => error message(s)
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
