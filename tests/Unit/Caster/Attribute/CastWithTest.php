<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster\Attribute;

use Attribute;
use MethorZ\Dto\Caster\Attribute\CastWith;
use MethorZ\Dto\Caster\ScalarCaster;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class CastWithTest extends TestCase
{
    public function testKeepsTheCasterClass(): void
    {
        $this->assertSame(ScalarCaster::class, (new CastWith(ScalarCaster::class))->casterClass);
    }

    public function testCanBeReadFromAConstructorParameter(): void
    {
        $dto = new class (1) {
            public function __construct(
                #[CastWith(ScalarCaster::class)]
                public int $value,
            ) {
            }
        };
        $parameter = (new ReflectionClass($dto))->getConstructor()?->getParameters()[0];

        $this->assertNotNull($parameter);
        $attributes = $parameter->getAttributes(CastWith::class);
        $this->assertCount(1, $attributes);
        $this->assertSame(ScalarCaster::class, $attributes[0]->newInstance()->casterClass);
    }

    public function testTargetsParametersAndProperties(): void
    {
        $attribute = (new ReflectionClass(CastWith::class))->getAttributes(Attribute::class)[0]->newInstance();

        $this->assertSame(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY, $attribute->flags);
    }
}
