<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

/**
 * Nested DTO fixture with a single int parameter
 */
final readonly class SizedItemDto
{
    public function __construct(
        public int $size,
    ) {
    }
}
