<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use MethorZ\Dto\Tests\Fixtures\SizedItemDto;

/**
 * DTO fixture whose collection type cannot be parsed
 */
final readonly class BrokenDocDto
{
    /**
     * @param list<SizedItemDto $items
     */
    public function __construct(
        public array $items = [],
    ) {
    }
}
