<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CasterRegistry;
use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\DtoCaster;
use MethorZ\Dto\Caster\ScalarCaster;
use MethorZ\Dto\Tests\Fixtures\IntFieldsDto;
use MethorZ\Dto\Tests\Fixtures\SimpleRequestDto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Covers the scalar fallback DtoCaster uses when it has no caster registry
 */
final class DtoCasterTest extends TestCase
{
    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testFallbackCastsExactIntegerValuesForIntParameters(): void
    {
        $caster = new DtoCaster();

        $fromString = $caster->instantiateDto(SimpleRequestDto::class, ['name' => 'Jane', 'age' => '42']);
        $fromFloat = $caster->instantiateDto(SimpleRequestDto::class, ['name' => 'Jane', 'age' => 7.0]);

        $this->assertInstanceOf(SimpleRequestDto::class, $fromString);
        $this->assertSame(42, $fromString->age);
        $this->assertInstanceOf(SimpleRequestDto::class, $fromFloat);
        $this->assertSame(7, $fromFloat->age);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testFallbackRejectsFractionalValuesForIntParameters(): void
    {
        $caster = new DtoCaster();

        $this->expectException(CastException::class);
        $caster->instantiateDto(SimpleRequestDto::class, ['name' => 'Jane', 'age' => '1.5']);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function boolProvider(): iterable
    {
        yield 'true' => [true];
        yield 'false' => [false];
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    #[DataProvider('boolProvider')]
    public function testFallbackRejectsBoolForIntParameters(bool $value): void
    {
        $caster = new DtoCaster();

        $this->expectException(CastException::class);
        $caster->instantiateDto(SimpleRequestDto::class, ['name' => 'Jane', 'age' => $value]);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    #[DataProvider('boolProvider')]
    public function testRegistryRejectsBoolForIntAndNullableIntParameters(bool $value): void
    {
        $caster = $this->createRegistryBackedCaster();

        foreach (['count', 'nullableCount', 'unionNullableCount', 'limit'] as $field) {
            try {
                $caster->instantiateDto(IntFieldsDto::class, ['count' => 1, $field => $value]);
                $this->fail("Expected CastException for bool in {$field}");
            } catch (CastException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testRejectsNullForRequiredNonNullableIntParameter(): void
    {
        foreach ([new DtoCaster(), $this->createRegistryBackedCaster()] as $caster) {
            try {
                $caster->instantiateDto(IntFieldsDto::class, ['count' => null]);
                $this->fail('Expected CastException for null in count');
            } catch (CastException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testKeepsNullAndDefaultsForNullableAndDefaultedIntParameters(): void
    {
        foreach ([new DtoCaster(), $this->createRegistryBackedCaster()] as $caster) {
            $dto = $caster->instantiateDto(
                IntFieldsDto::class,
                ['count' => '2', 'nullableCount' => null, 'unionNullableCount' => null],
            );

            $this->assertInstanceOf(IntFieldsDto::class, $dto);
            $this->assertSame(2, $dto->count);
            $this->assertNull($dto->nullableCount);
            $this->assertNull($dto->unionNullableCount);
            $this->assertSame(10, $dto->limit);
        }
    }

    private function createRegistryBackedCaster(): DtoCaster
    {
        $registry = new CasterRegistry();
        $registry->register(new ScalarCaster());
        $caster = new DtoCaster($registry);
        $registry->register($caster);

        return $caster;
    }
}
