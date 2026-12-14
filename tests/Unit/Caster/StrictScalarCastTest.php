<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\ScalarCaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Strict scalar casts: query-string coercion stays, lossy or surprising conversions throw
 */
final class StrictScalarCastTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function acceptedBoolProvider(): iterable
    {
        yield 'true' => [true, true];
        yield 'false' => [false, false];
        yield 'int 1' => [1, true];
        yield 'int 0' => [0, false];
        yield 'string 1' => ['1', true];
        yield 'string 0' => ['0', false];
        yield 'string true' => ['true', true];
        yield 'string false' => ['false', false];
        yield 'string TRUE' => ['TRUE', true];
        yield 'string False' => ['False', false];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('acceptedBoolProvider')]
    public function testBoolAcceptsQueryStringForms(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, ScalarCaster::castToBool($value));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function rejectedBoolProvider(): iterable
    {
        yield 'null' => [null];
        yield 'empty string' => [''];
        yield 'yes' => ['yes'];
        yield 'no' => ['no'];
        yield 'int 2' => [2];
        yield 'float 1.0' => [1.0];
        yield 'array' => [['x']];
        yield 'empty array' => [[]];
        yield 'object' => [new \stdClass()];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('rejectedBoolProvider')]
    public function testBoolRejectsEverythingElse(mixed $value): void
    {
        $this->expectException(CastException::class);
        ScalarCaster::castToBool($value);
    }

    /**
     * @return iterable<string, array{mixed, float}>
     */
    public static function acceptedFloatProvider(): iterable
    {
        yield 'float' => [1.5, 1.5];
        yield 'int' => [2, 2.0];
        yield 'numeric string' => ['12.34', 12.34];
        yield 'integer string' => ['3', 3.0];
        yield 'exponent string' => ['1e3', 1000.0];
        yield 'negative string' => ['-0.5', -0.5];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('acceptedFloatProvider')]
    public function testFloatAcceptsNumericValues(mixed $value, float $expected): void
    {
        $this->assertSame($expected, ScalarCaster::castToFloat($value));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function rejectedFloatProvider(): iterable
    {
        yield 'null' => [null];
        yield 'overflowing string' => ['1e999'];
        yield 'negative overflowing string' => ['-1e999'];
        yield 'INF' => [INF];
        yield 'NAN' => [NAN];
        yield 'empty string' => [''];
        yield 'non-numeric string' => ['abc'];
        yield 'bool' => [true];
        yield 'array' => [[1]];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('rejectedFloatProvider')]
    public function testFloatRejectsNonFiniteAndNonNumericValues(mixed $value): void
    {
        $this->expectException(CastException::class);
        ScalarCaster::castToFloat($value);
    }

    /**
     * @throws CastException
     */
    public function testStringAcceptsStringsAndIntegers(): void
    {
        $this->assertSame('abc', ScalarCaster::castToString('abc'));
        $this->assertSame('', ScalarCaster::castToString(''));
        $this->assertSame('123', ScalarCaster::castToString(123));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function rejectedStringProvider(): iterable
    {
        yield 'null' => [null];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'float' => [1.5];
        yield 'array' => [['x']];
        yield 'object' => [new \stdClass()];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('rejectedStringProvider')]
    public function testStringRejectsNonStringValues(mixed $value): void
    {
        $this->expectException(CastException::class);
        ScalarCaster::castToString($value);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function rejectedViaCasterProvider(): iterable
    {
        yield 'false string for bool' => ['bool', 'no'];
        yield 'array for bool' => ['bool', ['x']];
        yield 'null for float' => ['float', null];
        yield 'overflow for float' => ['float', '1e999'];
        yield 'null for string' => ['string', null];
        yield 'array for string' => ['string', ['x']];
    }

    /**
     * @throws \ReflectionException
     * @phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     * @throws CastException
     */
    #[DataProvider('rejectedViaCasterProvider')]
    public function testCasterRejectsWrongTypesForNonNullableParameters(string $type, mixed $value): void
    {
        $closure = match ($type) {
            'string' => fn (string $param) => null,
            'float' => fn (float $param) => null,
            default => fn (bool $param) => null,
        };
        $parameter = (new \ReflectionFunction($closure))->getParameters()[0];

        $this->expectException(CastException::class);
        (new ScalarCaster())->cast($value, $parameter);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     * @phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    public function testCasterCastsFalseStringToFalse(): void
    {
        $parameter = (new \ReflectionFunction(fn (bool $param) => null))->getParameters()[0];

        $this->assertFalse((new ScalarCaster())->cast('false', $parameter));
    }
}
