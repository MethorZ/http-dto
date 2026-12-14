<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

use DateTimeImmutable;
use MethorZ\Dto\Tests\Fixtures\Nested\LineItemDto as Line;
use Ramsey\Uuid\UuidInterface;

/**
 * DTO fixture with one optional collection parameter per supported PHPDoc notation
 *
 * Item types are written as short names: they resolve against this file's
 * namespace and imports.
 */
final readonly class CollectionTargetsDto
{
    /**
     * @param array<SizedItemDto> $sameNamespace
     * @param list<Line> $aliased
     * @param array<string> $tags
     * @param list<int> $ids
     * @param array<int, ExampleEnum> $statuses
     * @param array<DateTimeImmutable> $dates
     * @param array<UuidInterface>|null $uuids
     * @param list<list<int>> $matrix
     * @param array<?int> $maybeInts
     * @param array<bool> $flags
     * @param float[] $ratios
     * @param array<UnknownItemDto> $unknown
     */
    public function __construct(
        public array $sameNamespace = [],
        public array $aliased = [],
        public array $tags = [],
        public array $ids = [],
        public array $statuses = [],
        public array $dates = [],
        public ?array $uuids = null,
        public array $matrix = [],
        public array $maybeInts = [],
        public array $flags = [],
        public array $ratios = [],
        public array $unknown = [],
        /** @var list<SizedItemDto> */
        public array $promotedVar = [],
    ) {
    }
}
