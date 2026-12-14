<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

/**
 * DTO fixture with a parameter typed as a userland subclass of a built-in class
 */
final readonly class DateSubclassDto
{
    public function __construct(
        public ?ClientDate $when = null,
    ) {
    }
}
