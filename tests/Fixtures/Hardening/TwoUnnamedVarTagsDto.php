<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use MethorZ\Dto\Tests\Fixtures\SizedItemDto;

/**
 * DTO fixture with two unnamed @var tags in the constructor docblock
 */
final readonly class TwoUnnamedVarTagsDto
{
    /**
     * @var list<SizedItemDto>
     * @var list<int>
     */
    public function __construct(
        public array $items = [],
    ) {
    }
}
