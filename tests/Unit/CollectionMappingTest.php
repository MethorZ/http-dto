<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit;

use DateTimeImmutable;
use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\RequestDtoMapper;
use MethorZ\Dto\Tests\Fixtures\CollectionTargetsDto;
use MethorZ\Dto\Tests\Fixtures\ExampleEnum;
use MethorZ\Dto\Tests\Fixtures\Nested\LineItemDto;
use MethorZ\Dto\Tests\Fixtures\SizedItemDto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\UuidInterface;

/**
 * Collection items get the type their PHPDoc declares, or the request fails
 */
final class CollectionMappingTest extends TestCase
{
    private RequestDtoMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new RequestDtoMapper();
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testShortItemClassNameResolvesAgainstTheDeclaringNamespace(): void
    {
        $dto = $this->map(['sameNamespace' => [['size' => 1], ['size' => '2']]]);

        $this->assertSame(
            [SizedItemDto::class, SizedItemDto::class],
            array_map(self::className(...), $dto->sameNamespace),
        );
        $this->assertSame([1, 2], array_map(static fn (SizedItemDto $item): int => $item->size, $dto->sameNamespace));
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testAliasedImportIsResolved(): void
    {
        $dto = $this->map(['aliased' => [['sku' => 'A-1', 'quantity' => '3']]]);

        $this->assertCount(1, $dto->aliased);
        $this->assertInstanceOf(LineItemDto::class, $dto->aliased[0]);
        $this->assertSame(3, $dto->aliased[0]->quantity);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testPromotedPropertyVarTagIsUsed(): void
    {
        $dto = $this->map(['promotedVar' => [['size' => 4]]]);

        $this->assertCount(1, $dto->promotedVar);
        $this->assertInstanceOf(SizedItemDto::class, $dto->promotedVar[0]);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testListOfIntCastsItems(): void
    {
        $dto = $this->map(['ids' => ['1', 2, ' 3 ']]);

        $this->assertSame([1, 2, 3], $dto->ids);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testBackedEnumItemsAreCast(): void
    {
        $dto = $this->map(['statuses' => ['active', 'pending']]);

        $this->assertSame([ExampleEnum::ACTIVE, ExampleEnum::PENDING], $dto->statuses);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testDateTimeAndUuidItemsAreCast(): void
    {
        $dto = $this->map([
            'dates' => ['2026-01-02', '2026-01-02T10:00:00Z'],
            'uuids' => ['550e8400-e29b-41d4-a716-446655440000'],
        ]);

        $this->assertSame(
            [DateTimeImmutable::class, DateTimeImmutable::class],
            array_map(self::className(...), $dto->dates),
        );
        $this->assertIsArray($dto->uuids);
        $this->assertContainsOnlyInstancesOf(UuidInterface::class, $dto->uuids);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testNullForNullableCollectionStaysNull(): void
    {
        $dto = $this->map(['uuids' => null]);

        $this->assertNull($dto->uuids);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testNestedListsAndNullableItemsAndScalarItems(): void
    {
        $dto = $this->map([
            'matrix' => [[1, '2'], [3]],
            'maybeInts' => [1, null],
            'flags' => ['true', '0', false],
            'ratios' => ['1.5', 2],
        ]);

        $this->assertSame([[1, 2], [3]], $dto->matrix);
        $this->assertSame([1, null], $dto->maybeInts);
        $this->assertSame([true, false, false], $dto->flags);
        $this->assertSame([1.5, 2.0], $dto->ratios);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function rejectedCollectionProvider(): iterable
    {
        yield 'scalar item for DTO collection' => [['sameNamespace' => ['abc']], 'sameNamespace[0]'];
        yield 'invalid field in aliased item' => [
            ['aliased' => [['sku' => 'A', 'quantity' => 'x']]],
            'aliased[0].quantity',
        ];
        yield 'object-like item for string collection' => [['tags' => ['ok', ['nested']]], 'tags[1]'];
        yield 'null item for string collection' => [['tags' => [null]], 'tags[0]'];
        yield 'bool item for string collection' => [['tags' => [true]], 'tags[0]'];
        yield 'non-list for list' => [['ids' => ['a' => 1]], 'ids'];
        yield 'list with gaps' => [['ids' => [0 => 1, 2 => 2]], 'ids'];
        yield 'string key for int-keyed array' => [['statuses' => ['x' => 'active']], 'statuses[x]'];
        yield 'unknown enum value' => [['statuses' => ['bogus']], 'statuses[0]'];
        yield 'relative date item' => [['dates' => ['tomorrow']], 'dates[0]'];
        yield 'invalid item in nested list' => [['matrix' => [[1, 'x']]], 'matrix[0][1]'];
        yield 'non-list in nested list' => [['matrix' => [['a' => 1]]], 'matrix[0]'];
        yield 'null for non-nullable item' => [['ids' => [null]], 'ids[0]'];
        yield 'string "false" stays false, "no" is rejected' => [['flags' => ['no']], 'flags[0]'];
        yield 'overflowing float item' => [['ratios' => ['1e999']], 'ratios[0]'];
        yield 'unresolvable item class' => [['unknown' => [['a' => 1]]], 'unknown'];
        yield 'scalar for collection' => [['tags' => 'abc'], 'tags'];
    }

    /**
     * @param array<string, mixed> $body
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    #[DataProvider('rejectedCollectionProvider')]
    public function testCollectionValuesOfTheWrongTypeAreRejected(array $body, string $parameterPath): void
    {
        try {
            $this->map($body);
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertInstanceOf(CastException::class, $e->getPrevious());
            $this->assertSame($parameterPath, $e->getParameterPath());
        }
    }

    /**
     * @param array<string, mixed> $body
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    private function map(array $body): CollectionTargetsDto
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn($body);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);

        return $this->mapper->map(CollectionTargetsDto::class, $request);
    }

    private static function className(object $value): string
    {
        return $value::class;
    }
}
