<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Middleware;

use LogicException;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\Middleware\DtoValidationErrorMiddleware;
use MethorZ\Dto\Tests\Fixtures\Handler\TestErrorHandler;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class DtoValidationErrorMiddlewareTest extends TestCase
{
    public function testReturnsTheHandlerResponseWhenNothingFails(): void
    {
        $expected = (new Psr17Factory())->createResponse(200);
        $errorHandler = new TestErrorHandler((new Psr17Factory())->createResponse(400));
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($expected);

        $response = (new DtoValidationErrorMiddleware($errorHandler))->process(new ServerRequest('GET', '/'), $handler);

        $this->assertSame($expected, $response);
        $this->assertNull($errorHandler->capturedError);
    }

    public function testConvertsAValidationExceptionToTheErrorResponse(): void
    {
        $exception = ValidationException::fromErrors(['name' => ['required']]);

        $this->assertConverted($exception);
    }

    public function testConvertsAMappingExceptionToTheErrorResponse(): void
    {
        $this->assertConverted(MappingException::nonFiniteNumber());
    }

    public function testOtherExceptionsPropagate(): void
    {
        $errorHandler = new TestErrorHandler((new Psr17Factory())->createResponse(400));
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willThrowException(new LogicException('bug'));

        $this->expectException(LogicException::class);

        try {
            (new DtoValidationErrorMiddleware($errorHandler))->process(new ServerRequest('GET', '/'), $handler);
        } finally {
            $this->assertNull($errorHandler->capturedError);
        }
    }

    private function assertConverted(ValidationException|MappingException $exception): void
    {
        $errorResponse = (new Psr17Factory())->createResponse(422);
        $errorHandler = new TestErrorHandler($errorResponse);
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willThrowException($exception);

        $response = (new DtoValidationErrorMiddleware($errorHandler))->process(new ServerRequest('GET', '/'), $handler);

        $this->assertSame($errorResponse, $response);
        $this->assertSame($exception, $errorHandler->capturedError);
    }
}
