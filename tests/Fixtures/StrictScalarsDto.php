<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

/**
 * DTO fixture with one parameter per scalar type, all required
 */
final readonly class StrictScalarsDto
{
    public function __construct(
        public string $name,
        public float $ratio,
        public bool $active,
        public array $tags,
    ) {
    }
}
