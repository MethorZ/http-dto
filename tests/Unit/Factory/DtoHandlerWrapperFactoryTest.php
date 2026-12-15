<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Factory;

use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\Factory\DtoHandlerWrapperFactory;
use MethorZ\Dto\Handler\DtoHandlerWrapper;
use MethorZ\Dto\RequestDtoMapperInterface;
use MethorZ\Dto\Response\JsonResponseFactory;
use MethorZ\Dto\Tests\Fixtures\Handler\TestDtoHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestErrorHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use MethorZ\Dto\Tests\Fixtures\Handler\TestResponseDto;
use MethorZ\Dto\Tests\Support\ArrayContainer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

final class DtoHandlerWrapperFactoryTest extends TestCase
{
    public function testWrapsAHandlerThatMapsAndSerializes(): void
    {
        $psr17 = new Psr17Factory();
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willReturn(new TestRequestDto());
        $factory = new DtoHandlerWrapperFactory(
            $mapper,
            new JsonResponseFactory($psr17, $psr17),
            new TestErrorHandler($psr17->createResponse(400)),
        );

        $wrapper = $factory->wrap(new TestDtoHandler(new TestResponseDto('wrapped')));
        $response = $wrapper->handle(new ServerRequest('GET', '/'));

        $this->assertInstanceOf(DtoHandlerWrapper::class, $wrapper);
        $this->assertSame('{"value":"wrapped"}', (string) $response->getBody());
    }

    public function testWrappedHandlerUsesTheGivenErrorHandler(): void
    {
        $psr17 = new Psr17Factory();
        $errorResponse = $psr17->createResponse(422);
        $errorHandler = new TestErrorHandler($errorResponse);
        $exception = ValidationException::fromErrors(['name' => ['bad']]);
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willThrowException($exception);
        $factory = new DtoHandlerWrapperFactory($mapper, new JsonResponseFactory($psr17, $psr17), $errorHandler);

        $response = $factory
            ->wrap(new TestDtoHandler(new TestResponseDto('unused')))
            ->handle(new ServerRequest('GET', '/'));

        $this->assertSame($errorResponse, $response);
        $this->assertSame($exception, $errorHandler->capturedError);
    }

    public function testBuildsItselfFromTheContainer(): void
    {
        $psr17 = new Psr17Factory();
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willReturn(new TestRequestDto());
        $errorHandler = new TestErrorHandler($psr17->createResponse(400));
        $container = new ArrayContainer([
            RequestDtoMapperInterface::class => $mapper,
            ResponseFactoryInterface::class => $psr17,
            StreamFactoryInterface::class => $psr17,
            'dto.error_handler' => $errorHandler,
        ]);

        $factory = (new DtoHandlerWrapperFactory($mapper, new JsonResponseFactory($psr17, $psr17), $errorHandler))(
            $container,
        );

        $response = $factory
            ->wrap(new TestDtoHandler(new TestResponseDto('from-container')))
            ->handle(new ServerRequest('GET', '/'));

        $this->assertSame('{"value":"from-container"}', (string) $response->getBody());
    }
}
