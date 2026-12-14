<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use DateTime;

/**
 * DTO fixture with loosely typed parameters and parameters named like framework attributes
 */
final readonly class LooseInputDto
{
    public function __construct(
        public mixed $any = null,
        public int|float $amount = 0,
        public ?DateTime $when = null,
        public string $route = 'default',
        public ?string $handler = null,
    ) {
    }
}
