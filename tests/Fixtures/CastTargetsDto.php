<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

use DateTimeImmutable;
use Ramsey\Uuid\UuidInterface;

/**
 * DTO fixture with one optional parameter per built-in caster
 *
 * Every parameter has a default, so a request can send exactly one bad value.
 */
final readonly class CastTargetsDto
{
    /**
     * @param array<int, \MethorZ\Dto\Tests\Fixtures\SizedItemDto> $items
     * @param array<int> $counts
     */
    public function __construct(
        public ?int $amount = null,
        public ?float $price = null,
        public ?bool $flag = null,
        public ?DateTimeImmutable $occurredAt = null,
        public ?UuidInterface $id = null,
        public ?ExampleEnum $status = null,
        public ?SizedItemDto $box = null,
        public array $items = [],
        public array $counts = [],
    ) {
    }
}
