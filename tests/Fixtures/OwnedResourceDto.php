<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

use Ramsey\Uuid\UuidInterface;

/**
 * DTO fixture whose userId and ownerId come from route or auth attributes
 */
final readonly class OwnedResourceDto
{
    public function __construct(
        public string $name,
        public ?string $userId = null,
        public ?UuidInterface $ownerId = null,
    ) {
    }
}
