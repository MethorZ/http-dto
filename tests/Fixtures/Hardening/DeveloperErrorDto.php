<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use LogicException;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * DTO fixture whose validation callback has a bug
 */
final readonly class DeveloperErrorDto
{
    public function __construct(
        public string $name = 'x',
    ) {
    }

    #[Assert\Callback]
    public function check(): void
    {
        throw new LogicException('Bug in the validation callback');
    }
}
