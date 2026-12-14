<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\EnumCaster;
use MethorZ\Dto\Tests\Fixtures\ExampleEnum;
use MethorZ\Dto\Tests\Fixtures\PriorityEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnumCasterTest extends TestCase
{
    /**
     * @throws CastException
     */
    public function testCastsIntBackedEnumFromIntAndNumericString(): void
    {
        $this->assertSame(PriorityEnum::HIGH, EnumCaster::castToEnum(2, PriorityEnum::class));
        $this->assertSame(PriorityEnum::HIGH, EnumCaster::castToEnum('2', PriorityEnum::class));
        $this->assertSame(PriorityEnum::LOW, EnumCaster::castToEnum(PriorityEnum::LOW, PriorityEnum::class));
    }

    /**
     * @throws CastException
     */
    public function testCastsStringBackedEnum(): void
    {
        $case = ExampleEnum::cases()[0];

        $this->assertSame($case, EnumCaster::castToEnum($case->value, ExampleEnum::class));
    }

    /**
     * @return iterable<string, array{mixed, class-string<\BackedEnum>}>
     */
    public static function rejectedEnumProvider(): iterable
    {
        yield 'unknown int' => [3, PriorityEnum::class];
        yield 'fractional string' => ['1.5', PriorityEnum::class];
        yield 'bool for int enum' => [true, PriorityEnum::class];
        yield 'null' => [null, PriorityEnum::class];
        yield 'array' => [[1], PriorityEnum::class];
        yield 'unknown string' => ['no-such-case', ExampleEnum::class];
        yield 'bool for string enum' => [true, ExampleEnum::class];
        yield 'other enum case' => [PriorityEnum::LOW, ExampleEnum::class];
    }

    /**
     * @param class-string<\BackedEnum> $enumClass
     * @throws CastException
     */
    #[DataProvider('rejectedEnumProvider')]
    public function testRejectsValuesThatAreNoCase(mixed $value, string $enumClass): void
    {
        $this->expectException(CastException::class);
        EnumCaster::castToEnum($value, $enumClass);
    }
}
