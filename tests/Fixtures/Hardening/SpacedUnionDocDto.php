<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use MethorZ\Dto\Tests\Fixtures\SizedItemDto;

/**
 * DTO fixture whose collection type is a nullable union written with spaces
 */
final readonly class SpacedUnionDocDto
{
    /**
     * @param list<SizedItemDto> | null $items
     */
    public function __construct(
        public ?array $items = null,
    ) {
    }
}
