<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use MethorZ\Dto\Tests\Fixtures\SizedItemDto;

/**
 * DTO fixture with two named @var tags in the constructor docblock
 */
final readonly class TwoNamedVarTagsDto
{
    /**
     * @var list<SizedItemDto> $items
     * @var list<int> $ids
     */
    public function __construct(
        public array $items = [],
        public array $ids = [],
    ) {
    }
}
