<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Middleware;

use JsonException;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\Middleware\DtoParameterInjectionMiddleware;
use MethorZ\Dto\RequestDtoMapperInterface;
use MethorZ\Dto\Response\EmptyResponse;
use MethorZ\Dto\Response\JsonResponseFactory;
use MethorZ\Dto\Tests\Fixtures\Handler\TestErrorHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestMappedPipelineHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestNoInvokeHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestOneParameterHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestPipelineHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use MethorZ\Dto\Tests\Fixtures\Handler\TestResponseDto;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class DtoParameterInjectionMiddlewareTest extends TestCase
{
    private Psr17Factory $psr17;
    private TestErrorHandler $errorHandler;

    protected function setUp(): void
    {
        $this->psr17 = new Psr17Factory();
        $this->errorHandler = new TestErrorHandler($this->psr17->createResponse(400));
    }

    public function testSerializesAResponseDtoToJson(): void
    {
        $handler = new TestPipelineHandler(new TestResponseDto('payload'));
        $dto = new TestRequestDto('mapped');

        $response = $this->middleware($this->mapperReturning($dto))
            ->process(new ServerRequest('POST', '/'), $handler);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame('{"value":"payload"}', (string) $response->getBody());
        $this->assertSame($dto, $handler->receivedDto);
    }

    public function testPassesARawResponseThroughUnchanged(): void
    {
        $raw = $this->psr17->createResponse(201)->withHeader('Content-Type', 'text/csv');
        $handler = new TestPipelineHandler($raw);

        $response = $this->middleware($this->mapperReturning(new TestRequestDto()))
            ->process(new ServerRequest('POST', '/'), $handler);

        $this->assertSame($raw, $response);
    }

    public function testEmptyResponseDtoGivesAnEmptyNoContentResponse(): void
    {
        $handler = new TestPipelineHandler(new EmptyResponse());

        $response = $this->middleware($this->mapperReturning(new TestRequestDto()))
            ->process(new ServerRequest('DELETE', '/'), $handler);

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', (string) $response->getBody());
    }

    public function testHandlersThatAreNotDtoHandlersAreCalledDirectly(): void
    {
        $mapper = $this->createMock(RequestDtoMapperInterface::class);
        $mapper->expects($this->never())->method('map');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturn($this->psr17->createResponse(204));

        $response = $this->middleware($mapper)->process(new ServerRequest('GET', '/'), $handler);

        $this->assertSame(204, $response->getStatusCode());
    }

    public function testValidationFailureGoesToTheErrorHandler(): void
    {
        $exception = ValidationException::fromErrors(['name' => ['too short']]);
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willThrowException($exception);

        $response = $this->middleware($mapper)->process(
            new ServerRequest('POST', '/'),
            new TestPipelineHandler(new TestResponseDto('unused')),
        );

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame($exception, $this->errorHandler->capturedError);
    }

    public function testMappingFailureGoesToTheErrorHandler(): void
    {
        $exception = MappingException::malformedJson(new JsonException('Syntax error'));
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willThrowException($exception);

        $this->middleware($mapper)->process(
            new ServerRequest('POST', '/'),
            new TestPipelineHandler(new TestResponseDto('unused')),
        );

        $this->assertSame($exception, $this->errorHandler->capturedError);
    }

    public function testMisconfiguredHandlerGoesToTheErrorHandler(): void
    {
        $mapper = $this->createMock(RequestDtoMapperInterface::class);
        $mapper->expects($this->never())->method('map');

        $this->middleware($mapper)->process(new ServerRequest('POST', '/'), new TestOneParameterHandler());

        $this->assertInstanceOf(MappingException::class, $this->errorHandler->capturedError);
        $this->assertStringContainsString('at least 2 parameters', $this->errorHandler->capturedError->getMessage());
    }

    public function testHandlerWithoutInvokeGoesToTheErrorHandler(): void
    {
        $this->middleware($this->createStub(RequestDtoMapperInterface::class))
            ->process(new ServerRequest('POST', '/'), new TestNoInvokeHandler());

        $this->assertInstanceOf(MappingException::class, $this->errorHandler->capturedError);
        $this->assertStringContainsString('__invoke()', $this->errorHandler->capturedError->getMessage());
    }

    public function testAttributeTakesPrecedenceOverTheParameterType(): void
    {
        $dto = new TestRequestDto('from-attribute');
        $mapper = $this->createMock(RequestDtoMapperInterface::class);
        $mapper->expects($this->once())->method('map')->with(TestRequestDto::class)->willReturn($dto);
        $handler = new TestMappedPipelineHandler();

        $response = $this->middleware($mapper)->process(new ServerRequest('POST', '/'), $handler);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame($dto, $handler->receivedDto);
    }

    private function middleware(RequestDtoMapperInterface $mapper): DtoParameterInjectionMiddleware
    {
        return new DtoParameterInjectionMiddleware(
            $mapper,
            new JsonResponseFactory($this->psr17, $this->psr17),
            $this->errorHandler,
        );
    }

    private function mapperReturning(object $dto): RequestDtoMapperInterface
    {
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willReturn($dto);

        return $mapper;
    }
}
