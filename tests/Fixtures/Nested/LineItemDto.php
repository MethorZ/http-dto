<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Nested;

/**
 * Collection item DTO in another namespace, imported under an alias by CollectionTargetsDto
 */
final readonly class LineItemDto
{
    public function __construct(
        public string $sku,
        public int $quantity,
    ) {
    }
}
