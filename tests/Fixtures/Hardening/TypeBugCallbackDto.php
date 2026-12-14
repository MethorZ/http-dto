<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * DTO fixture whose validation callback has a type bug unrelated to the client value
 */
final readonly class TypeBugCallbackDto
{
    public function __construct(
        public mixed $note = 'x',
    ) {
    }

    #[Assert\Callback]
    public function check(): void
    {
        self::needsString(42);
    }

    private static function needsString(string $value): string
    {
        return $value;
    }
}
