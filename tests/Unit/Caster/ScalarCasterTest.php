<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\ScalarCaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;

final class ScalarCasterTest extends TestCase
{
    private ScalarCaster $caster;

    protected function setUp(): void
    {
        $this->caster = new ScalarCaster();
    }

    public function testSupportsStringType(): void
    {
        $param = $this->createParameter('string');
        $this->assertTrue($this->caster->supports($param));
    }

    public function testSupportsIntType(): void
    {
        $param = $this->createParameter('int');
        $this->assertTrue($this->caster->supports($param));
    }

    public function testSupportsFloatType(): void
    {
        $param = $this->createParameter('float');
        $this->assertTrue($this->caster->supports($param));
    }

    public function testSupportsBoolType(): void
    {
        $param = $this->createParameter('bool');
        $this->assertTrue($this->caster->supports($param));
    }

    public function testSupportsArrayType(): void
    {
        // Arrays are now handled by CollectionCaster, not ScalarCaster
        $param = $this->createParameter('array');
        $this->assertFalse($this->caster->supports($param));
    }

    public function testSupportsMixedType(): void
    {
        $param = $this->createParameter('mixed');
        $this->assertTrue($this->caster->supports($param));
    }

    public function testCastsToString(): void
    {
        $param = $this->createParameter('string');
        $result = $this->caster->cast(123, $param);
        $this->assertSame('123', $result);
    }

    public function testCastsToInt(): void
    {
        $param = $this->createParameter('int');
        $result = $this->caster->cast('456', $param);
        $this->assertSame(456, $result);
    }

    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function exactIntegerProvider(): iterable
    {
        yield 'int' => [42, 42];
        yield 'digit string' => ['456', 456];
        yield 'negative string' => ['-3', -3];
        yield 'explicit plus sign' => ['+4', 4];
        yield 'leading zeros' => ['007', 7];
        yield 'surrounding whitespace' => [" 4 \n", 4];
        yield 'negative zero string' => ['-0', 0];
        yield 'max int string' => ['9223372036854775807', PHP_INT_MAX];
        yield 'min int string' => ['-9223372036854775808', PHP_INT_MIN];
        yield 'whole float' => [2.0, 2];
        yield 'negative whole float' => [-5.0, -5];
        yield 'negative zero float' => [-0.0, 0];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('exactIntegerProvider')]
    public function testCastsExactIntegerValuesToInt(mixed $value, int $expected): void
    {
        $param = $this->createParameter('int');
        $this->assertSame($expected, $this->caster->cast($value, $param));
        $this->assertSame($expected, ScalarCaster::castToInt($value));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function inexactNumericProvider(): iterable
    {
        yield 'fractional string' => ['1.5'];
        yield 'negative fractional string' => ['-0.5'];
        yield 'whole decimal string' => ['2.0'];
        yield 'leading dot string' => ['.5'];
        yield 'exponent string' => ['1e3'];
        yield 'overflow string' => ['9223372036854775808'];
        yield 'underflow string' => ['-9223372036854775809'];
        yield 'fractional float' => [2.5];
        yield 'float beyond int range' => [1.0e19];
        yield 'float at 2^63' => [(float) PHP_INT_MAX];
        yield 'infinity' => [INF];
        yield 'not a number' => [NAN];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('inexactNumericProvider')]
    public function testRejectsNumericValuesThatAreNotExactIntegers(mixed $value): void
    {
        $param = $this->createParameter('int');

        $this->expectException(CastException::class);
        $this->caster->cast($value, $param);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function nonIntegerProvider(): iterable
    {
        yield 'null' => [null];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'non-numeric string' => ['abc'];
        yield 'empty string' => [''];
        yield 'array' => [['1']];
        yield 'object' => [new \stdClass()];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('nonIntegerProvider')]
    public function testRejectsNonIntegerValuesForNonNullableInt(mixed $value): void
    {
        $param = $this->createParameter('int');

        $this->expectException(CastException::class);
        $this->caster->cast($value, $param);
    }

    /**
     * @throws CastException
     */
    #[DataProvider('nonIntegerProvider')]
    public function testCastToIntRejectsNonIntegerValues(mixed $value): void
    {
        $this->expectException(CastException::class);
        ScalarCaster::castToInt($value);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testKeepsNullForNullableInt(): void
    {
        foreach ($this->createNullableIntParameters() as $param) {
            $this->assertNull($this->caster->cast(null, $param));
        }
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testRejectsBoolForNullableInt(): void
    {
        foreach ($this->createNullableIntParameters() as $param) {
            try {
                $this->caster->cast(false, $param);
                $this->fail('Expected CastException for false in ' . $param->getName());
            } catch (CastException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCastsToFloat(): void
    {
        $param = $this->createParameter('float');
        $result = $this->caster->cast('12.34', $param);
        $this->assertSame(12.34, $result);
    }

    public function testCastsToBool(): void
    {
        $param = $this->createParameter('bool');
        $this->assertTrue($this->caster->cast(1, $param));
        $this->assertFalse($this->caster->cast(0, $param));
    }

    // testCastsToArray removed - arrays are now handled by CollectionCaster

    public function testHandlesNullableTypes(): void
    {
        $param = $this->createParameter('?string');
        $result = $this->caster->cast(null, $param);
        $this->assertNull($result);
    }

    /**
     * Create a reflection parameter for testing
     *
     * @phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    private function createParameter(string $type): ReflectionParameter
    {
        $closure = match ($type) {
            'string' => fn (string $param) => null,
            'int' => fn (int $param) => null,
            'float' => fn (float $param) => null,
            'bool' => fn (bool $param) => null,
            'array' => fn (array $param) => null,
            'mixed' => fn (mixed $param) => null,
            '?string' => fn (?string $param) => null,
            default => throw new \InvalidArgumentException("Unsupported type: {$type}"),
        };

        $reflection = new \ReflectionFunction($closure);
        $params = $reflection->getParameters();

        return $params[0];
    }

    /**
     * Parameters declared as ?int and as int|null
     *
     * @return list<ReflectionParameter>
     * @throws \ReflectionException
     * @phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    private function createNullableIntParameters(): array
    {
        $reflection = new \ReflectionFunction(fn (?int $shortForm, int|null $unionForm) => null);

        return $reflection->getParameters();
    }
}
