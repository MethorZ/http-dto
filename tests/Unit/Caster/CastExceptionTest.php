<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use MethorZ\Dto\Caster\CastException;
use PHPUnit\Framework\TestCase;

final class CastExceptionTest extends TestCase
{
    public function testCanCreateException(): void
    {
        $exception = new CastException('Cast failed');

        $this->assertInstanceOf(CastException::class, $exception);
        $this->assertSame('Cast failed', $exception->getMessage());
    }

    public function testExceptionExtendsRuntimeException(): void
    {
        $exception = new CastException('Test');

        $this->assertInstanceOf(\RuntimeException::class, $exception);
    }

    public function testCanIncludePreviousException(): void
    {
        $previous = new \Exception('Original error');
        $exception = new CastException('Cast failed', 0, $previous);

        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testForParameterNamesTheParameterAndKeepsTheReason(): void
    {
        $original = CastException::invalidValue('int', 'abc', 'Value is not an integer');

        $exception = CastException::forParameter('amount', $original);

        $this->assertSame(
            'Cannot cast parameter "$amount": Cannot cast value of type "string" to "int": Value is not an integer',
            $exception->getMessage(),
        );
        $this->assertSame($original, $exception->getPrevious());
    }

    public function testForParameterJoinsNestedNamesAndCollectionKeys(): void
    {
        $original = CastException::invalidValue('int', 'abc', 'Value is not an integer');

        $exception = CastException::forParameter(
            'items',
            CastException::forParameter('[2]', CastException::forParameter('size', $original)),
        );

        $this->assertSame(
            'Cannot cast parameter "$items[2].size": '
            . 'Cannot cast value of type "string" to "int": Value is not an integer',
            $exception->getMessage(),
        );
    }

    public function testCastFailedKeepsTheParameterNamedByThePreviousException(): void
    {
        $named = CastException::forParameter(
            'size',
            CastException::invalidValue('int', 'abc', 'Value is not an integer'),
        );

        $exception = CastException::forParameter('box', CastException::castFailed('SizedItemDto', [], $named));

        $this->assertSame(
            'Cannot cast parameter "$box.size": Cannot cast value of type "string" to "int": Value is not an integer',
            $exception->getMessage(),
        );
    }

    public function testCastFailedWithoutANamedPreviousExceptionIsUnchanged(): void
    {
        $exception = CastException::castFailed('DateTimeImmutable', 'x', new \Exception('bad date'));

        $this->assertSame('Failed to cast value of type "string" to "DateTimeImmutable"', $exception->getMessage());
    }
}
