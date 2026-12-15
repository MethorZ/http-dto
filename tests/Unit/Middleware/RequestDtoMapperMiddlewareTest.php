<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Middleware;

use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\Middleware\RequestDtoMapperMiddleware;
use MethorZ\Dto\RequestDtoMapperInterface;
use MethorZ\Dto\Tests\Fixtures\Handler\TestMappedPipelineHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class RequestDtoMapperMiddlewareTest extends TestCase
{
    public function testAttachesTheMappedDtoUnderTheAttributeName(): void
    {
        $dto = new TestRequestDto('mapped');
        $mapper = $this->createMock(RequestDtoMapperInterface::class);
        $mapper->expects($this->once())->method('map')->with(TestRequestDto::class)->willReturn($dto);
        $handler = new TestMappedPipelineHandler();

        $response = (new RequestDtoMapperMiddleware($mapper))->process(new ServerRequest('POST', '/'), $handler);

        $this->assertSame(202, $response->getStatusCode());
        $this->assertSame($dto, $handler->receivedDto);
    }

    public function testHandlerWithoutAttributeIsCalledWithoutMapping(): void
    {
        $mapper = $this->createMock(RequestDtoMapperInterface::class);
        $mapper->expects($this->never())->method('map');
        $request = new ServerRequest('GET', '/');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with($this->identicalTo($request))
            ->willReturn(new Response(204));

        $response = (new RequestDtoMapperMiddleware($mapper))->process($request, $handler);

        $this->assertSame(204, $response->getStatusCode());
    }

    public function testValidationExceptionPropagatesToTheErrorMiddleware(): void
    {
        $exception = ValidationException::fromErrors(['name' => ['required']]);
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willThrowException($exception);
        $handler = new TestMappedPipelineHandler();

        $this->expectExceptionObject($exception);

        (new RequestDtoMapperMiddleware($mapper))->process(new ServerRequest('POST', '/'), $handler);
    }

    public function testMappingExceptionPropagatesToTheErrorMiddleware(): void
    {
        $exception = MappingException::nonFiniteNumber();
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willThrowException($exception);

        $this->expectExceptionObject($exception);

        (new RequestDtoMapperMiddleware($mapper))
            ->process(new ServerRequest('POST', '/'), new TestMappedPipelineHandler());
    }
}
