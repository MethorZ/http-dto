<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Exception;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Exception\MappingException;
use PHPUnit\Framework\TestCase;

final class MappingExceptionTest extends TestCase
{
    public function testNoConstructorException(): void
    {
        $exception = MappingException::noConstructor('TestClass');

        $this->assertInstanceOf(MappingException::class, $exception);
        $this->assertStringContainsString('TestClass', $exception->getMessage());
        $this->assertStringContainsString('constructor', $exception->getMessage());
        // A developer error: the client sees generic text
        $this->assertStringNotContainsString('TestClass', $exception->getClientMessage());
    }

    public function testMissingParameterException(): void
    {
        $exception = MappingException::missingRequiredParameter('TestClass', 'paramName');

        $this->assertInstanceOf(MappingException::class, $exception);
        $this->assertSame('Required parameter "paramName" is missing from request', $exception->getMessage());
        $this->assertSame($exception->getMessage(), $exception->getClientMessage());
        $this->assertSame('paramName', $exception->getParameterPath());
        $this->assertSame('TestClass', $exception->getDtoClass());
    }

    public function testInstantiationFailedException(): void
    {
        $previous = new \Exception('Original error in /srv/app/src/Secret.php');
        $exception = MappingException::instantiationFailed('TestClass', $previous);

        $this->assertInstanceOf(MappingException::class, $exception);
        $this->assertSame('The request could not be mapped to the expected input', $exception->getMessage());
        $this->assertSame($exception->getMessage(), $exception->getClientMessage());
        $this->assertStringNotContainsString('TestClass', $exception->getMessage());
        $this->assertStringNotContainsString('Original error', $exception->getMessage());
        $this->assertSame('TestClass', $exception->getDtoClass());
        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testInstantiationFailedNamesTheParameterOfACastFailure(): void
    {
        $cast = CastException::forParameter('items', CastException::forParameter('[0]', CastException::invalidValue(
            'int',
            'x',
            'Value is not an integer',
        )));
        $exception = MappingException::instantiationFailed('TestClass', $cast);

        $this->assertSame('Invalid value for parameter "$items[0]"', $exception->getMessage());
        $this->assertSame('items[0]', $exception->getParameterPath());
        $this->assertSame($cast, $exception->getPrevious());
    }

    public function testUnsafeMessagesAreReplacedForTheClient(): void
    {
        $exception = new MappingException('Failed to analyze handler signature: Class "App\\Secret" not found');

        $this->assertSame('The request could not be mapped to the expected input', $exception->getClientMessage());
    }

    public function testMalformedJson(): void
    {
        $previous = new \JsonException('Syntax error');
        $exception = MappingException::malformedJson($previous);

        $this->assertSame('Request body is not valid JSON', $exception->getMessage());
        $this->assertSame($exception->getMessage(), $exception->getClientMessage());
        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testLongParameterPathIsBoundedInTheClientMessage(): void
    {
        $path = str_repeat('items[x].', 40) . 'size';
        $cast = CastException::forParameter($path, CastException::invalidValue('int', 'x', 'Value is not an integer'));
        $exception = MappingException::instantiationFailed('App\\Dto\\X', $cast);

        $this->assertLessThanOrEqual(150, strlen($exception->getClientMessage()));
        $this->assertStringEndsWith('..."', $exception->getClientMessage());
        $this->assertStringStartsWith(
            'Invalid value for parameter "$items[x].items[x].',
            $exception->getClientMessage(),
        );
        $this->assertSame($path, $exception->getParameterPath());
    }

    public function testShortParameterPathIsNotShortened(): void
    {
        $cast = CastException::forParameter('size', CastException::invalidValue('int', 'x', 'Value is not an integer'));
        $exception = MappingException::instantiationFailed('App\\Dto\\X', $cast);

        $this->assertSame('Invalid value for parameter "$size"', $exception->getClientMessage());
    }
}
