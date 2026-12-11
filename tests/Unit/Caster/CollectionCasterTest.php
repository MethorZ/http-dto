<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\CollectionCaster;
use MethorZ\Dto\Caster\CasterRegistry;
use MethorZ\Dto\Caster\DtoCaster;
use MethorZ\Dto\Caster\ScalarCaster;
use MethorZ\Dto\Tests\Fixtures\IntFieldsDto;
use MethorZ\Dto\Tests\Fixtures\NestedDto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;

final class CollectionCasterTest extends TestCase
{
    public function testCastsCollectionOfDtos(): void
    {
        $registry = new CasterRegistry();
        $dtoCaster = new DtoCaster($registry);
        $registry->register($dtoCaster);

        $caster = new CollectionCaster($registry, $dtoCaster);

        // Create a test parameter with PHPDoc array<int, NestedDto>
        $parameter = $this->createParameter();

        $value = [
            ['street' => '123 Main St', 'city' => 'Test City', 'zipCode' => '12345'],
            ['street' => '456 Elm St', 'city' => 'Another City', 'zipCode' => '67890'],
        ];

        $result = $caster->cast($value, $parameter);

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertInstanceOf(NestedDto::class, $result[0]);
        $this->assertSame('123 Main St', $result[0]->street);
        $this->assertInstanceOf(NestedDto::class, $result[1]);
        $this->assertSame('456 Elm St', $result[1]->street);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testCastsIntCollectionItemsThatAreExactIntegers(): void
    {
        $caster = new CollectionCaster();

        $result = $caster->cast(['1', '-2', '007', 4.0], $this->createIntParameter());

        $this->assertSame([1, -2, 7, 4], $result);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testRejectsFractionalIntCollectionItems(): void
    {
        $caster = new CollectionCaster();

        $this->expectException(CastException::class);
        $caster->cast(['1', '1.5'], $this->createIntParameter());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function nonIntegerItemProvider(): iterable
    {
        yield 'null' => [null];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'non-numeric string' => ['abc'];
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    #[DataProvider('nonIntegerItemProvider')]
    public function testRejectsNonIntegerIntCollectionItems(mixed $item): void
    {
        $caster = new CollectionCaster();

        $this->expectException(CastException::class);
        $caster->cast([1, $item], $this->createIntParameter());
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testFallbackRejectsBoolForIntParameterOfCollectionDto(): void
    {
        // No DtoCaster and no registry: items go through the basic castToDto() fallback
        $caster = new CollectionCaster();

        $this->expectException(CastException::class);
        $caster->cast([['count' => true]], $this->createIntFieldsParameter());
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testRegistryRejectsNullAndBoolForIntParameterOfCollectionDto(): void
    {
        $caster = $this->createRegistryBackedCaster();

        foreach ([['count' => null], ['count' => false]] as $item) {
            try {
                $caster->cast([$item], $this->createIntFieldsParameter());
                $this->fail('Expected CastException for ' . var_export($item, true));
            } catch (CastException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testKeepsNullAndDefaultsForNullableIntParametersOfCollectionDto(): void
    {
        $item = ['count' => '3', 'nullableCount' => null, 'unionNullableCount' => null];

        foreach ([new CollectionCaster(), $this->createRegistryBackedCaster()] as $caster) {
            $result = $caster->cast([$item], $this->createIntFieldsParameter());

            $this->assertIsArray($result);
            $this->assertInstanceOf(IntFieldsDto::class, $result[0]);
            $this->assertSame(3, $result[0]->count);
            $this->assertNull($result[0]->nullableCount);
            $this->assertNull($result[0]->unionNullableCount);
            $this->assertSame(10, $result[0]->limit);
        }
    }

    private function createRegistryBackedCaster(): CollectionCaster
    {
        $registry = new CasterRegistry();
        $registry->register(new ScalarCaster());
        $dtoCaster = new DtoCaster($registry);
        $registry->register($dtoCaster);

        return new CollectionCaster($registry, $dtoCaster);
    }

    /**
     * Helper method to create a ReflectionParameter with array<IntFieldsDto> type hint
     *
     * @param array<\MethorZ\Dto\Tests\Fixtures\IntFieldsDto> $items
     * @throws \ReflectionException
     * @phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    private function createIntFieldsParameter(array $items = []): ReflectionParameter
    {
        $reflection = new \ReflectionMethod($this, 'createIntFieldsParameter');
        return $reflection->getParameters()[0];
    }

    /**
     * Helper method to create a ReflectionParameter with array<int> type hint
     *
     * @param array<int> $ids
     * @throws \ReflectionException
     * @phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    private function createIntParameter(array $ids = []): ReflectionParameter
    {
        $reflection = new \ReflectionMethod($this, 'createIntParameter');
        return $reflection->getParameters()[0];
    }

    /**
     * Helper method to create a ReflectionParameter with array<NestedDto> type hint
     *
     * @param array<int, \MethorZ\Dto\Tests\Fixtures\NestedDto> $items
     * @phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    private function createParameter(array $items = []): ReflectionParameter
    {
        $reflection = new \ReflectionMethod($this, 'createParameter');
        return $reflection->getParameters()[0];
    }
}
