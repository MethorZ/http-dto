<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\DtoCaster;
use MethorZ\Dto\Tests\Fixtures\StrictScalarsDto;
use MethorZ\Dto\Tests\Fixtures\UnionTypeDto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The fallback casts of DtoCaster (no registry) are as strict as the registry casters
 */
final class DtoCasterStrictTest extends TestCase
{
    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testFallbackCoercesQueryStringScalars(): void
    {
        $dto = (new DtoCaster())->instantiateDto(
            StrictScalarsDto::class,
            ['name' => 7, 'ratio' => '0.25', 'active' => 'false', 'tags' => ['a']],
        );

        $this->assertInstanceOf(StrictScalarsDto::class, $dto);
        $this->assertSame('7', $dto->name);
        $this->assertSame(0.25, $dto->ratio);
        $this->assertFalse($dto->active);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function rejectedProvider(): iterable
    {
        $valid = ['name' => 'n', 'ratio' => 1.0, 'active' => true, 'tags' => []];

        yield 'false-looking string for bool' => [['active' => 'no'] + $valid];
        yield 'array for bool' => [['active' => ['x']] + $valid];
        yield 'overflow for float' => [['ratio' => '1e999'] + $valid];
        yield 'null for float' => [['ratio' => null] + $valid];
        yield 'null for string' => [['name' => null] + $valid];
        yield 'array for string' => [['name' => ['x']] + $valid];
        yield 'string for array' => [['tags' => 'x'] + $valid];
    }

    /**
     * @param array<string, mixed> $data
     * @throws \ReflectionException
     * @throws CastException
     */
    #[DataProvider('rejectedProvider')]
    public function testFallbackRejectsWrongTypes(array $data): void
    {
        $this->expectException(CastException::class);
        (new DtoCaster())->instantiateDto(StrictScalarsDto::class, $data);
    }

    /**
     * @throws CastException
     * @throws \ReflectionException
     */
    public function testNestedDtoIsInstantiatedWithoutWeakCoercion(): void
    {
        $this->expectException(\TypeError::class);
        (new DtoCaster())->instantiateDto(UnionTypeDto::class, ['value' => true]);
    }
}
