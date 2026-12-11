<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

/**
 * DTO fixture with required, nullable and defaulted int parameters
 */
final readonly class IntFieldsDto
{
    public function __construct(
        public int $count,
        public ?int $nullableCount = null,
        public int|null $unionNullableCount = null,
        public int $limit = 10,
    ) {
    }
}
