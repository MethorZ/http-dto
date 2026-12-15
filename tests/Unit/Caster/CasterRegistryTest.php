<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\Attribute\CastWith;
use MethorZ\Dto\Caster\CasterInterface;
use MethorZ\Dto\Caster\CasterRegistry;
use MethorZ\Dto\Caster\ScalarCaster;
use MethorZ\Dto\Caster\UuidCaster;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;
use ReflectionParameter;

final class CasterRegistryTest extends TestCase
{
    public function testCanRegisterCaster(): void
    {
        $registry = new CasterRegistry();
        $caster = new ScalarCaster();

        $registry->register($caster);

        // Registration must not throw
        $this->expectNotToPerformAssertions();
    }

    public function testCanGetCasterForParameter(): void
    {
        $registry = new CasterRegistry();
        $caster = new ScalarCaster();
        $registry->register($caster);

        $param = $this->createParameter('string');
        $result = $registry->resolve($param);

        $this->assertInstanceOf(CasterInterface::class, $result);
    }

    public function testReturnsNullWhenNoCasterFound(): void
    {
        $registry = new CasterRegistry();

        $param = $this->createParameter('SomeCustomType');
        $result = $registry->resolve($param);

        $this->assertNull($result);
    }

    public function testMultipleCastersCanBeRegistered(): void
    {
        $registry = new CasterRegistry();
        $caster1 = new ScalarCaster();
        $caster2 = $this->createStub(CasterInterface::class);

        $registry->register($caster1);
        $registry->register($caster2);

        // Registering both must not throw
        $this->expectNotToPerformAssertions();
    }

    public function testReturnsFirstMatchingCaster(): void
    {
        $registry = new CasterRegistry();
        $caster1 = new ScalarCaster();
        $registry->register($caster1);

        $param = $this->createParameter('string');
        $result = $registry->resolve($param);

        // Should return the scalar caster for string type
        $this->assertInstanceOf(ScalarCaster::class, $result);
    }

    public function testCastWithAttributeWinsOverRegisteredCasters(): void
    {
        $registry = new CasterRegistry();
        $registry->register(new ScalarCaster());

        // phpcs:ignore SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter -- Intentional: parameter used for attribute reflection
        $function = new ReflectionFunction(fn (#[CastWith(UuidCaster::class)] string $id) => null);
        $parameter = $function->getParameters()[0];

        $this->assertInstanceOf(UuidCaster::class, $registry->resolve($parameter));
    }

    private function createParameter(string $type): ReflectionParameter
    {
        // phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter -- Intentional: parameters used for type reflection
        $closure = match ($type) {
            'string' => fn (string $param) => null,
            'int' => fn (int $param) => null,
            'SomeCustomType' => fn (\stdClass $param) => null,
            default => throw new \InvalidArgumentException("Unsupported type: {$type}"),
        };
        // phpcs:enable

        $reflection = new \ReflectionFunction($closure);
        $params = $reflection->getParameters();

        return $params[0];
    }
}
