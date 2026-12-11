<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\DtoCaster;
use MethorZ\Dto\Tests\Fixtures\SimpleRequestDto;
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
}
