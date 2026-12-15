<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\UuidCaster;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use ReflectionFunction;
use ReflectionParameter;

final class UuidCasterTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    public function testCastsAUuidString(): void
    {
        $uuid = UuidCaster::castToUuid(self::UUID);

        $this->assertSame(self::UUID, $uuid->toString());
    }

    public function testKeepsAnExistingUuid(): void
    {
        $uuid = Uuid::fromString(self::UUID);

        $this->assertSame($uuid, UuidCaster::castToUuid($uuid));
    }

    public function testRejectsAnInvalidString(): void
    {
        $this->expectException(CastException::class);

        UuidCaster::castToUuid('not-a-uuid');
    }

    public function testRejectsANonString(): void
    {
        $this->expectException(CastException::class);
        $this->expectExceptionMessage('Expected valid UUID string');

        UuidCaster::castToUuid(42);
    }

    public function testNullStaysNullForANullableParameter(): void
    {
        $this->assertNull((new UuidCaster())->cast(null, $this->parameter(static fn (?UuidInterface $id) => $id)));
    }

    public function testNullIsRejectedForANonNullableParameter(): void
    {
        $this->expectException(CastException::class);

        (new UuidCaster())->cast(null, $this->parameter(static fn (UuidInterface $id) => $id));
    }

    public function testSupportsOnlyUuidTypes(): void
    {
        $caster = new UuidCaster();

        $this->assertTrue($caster->supports($this->parameter(static fn (UuidInterface $id) => $id)));
        $this->assertTrue($caster->supports($this->parameter(static fn (Uuid $id) => $id)));
        $this->assertFalse($caster->supports($this->parameter(static fn (string $id) => $id)));
        $this->assertFalse($caster->supports($this->parameter(static fn (UuidInterface|string $id) => $id)));
        $this->assertFalse($caster->supports($this->parameter(static fn ($id) => $id)));
    }

    private function parameter(callable $function): ReflectionParameter
    {
        return (new ReflectionFunction($function(...)))->getParameters()[0];
    }
}
