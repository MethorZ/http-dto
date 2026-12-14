<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

/**
 * DTO fixture with a union type that no built-in caster handles
 */
final readonly class UnionTypeDto
{
    public function __construct(
        public int|string $value,
    ) {
    }
}
