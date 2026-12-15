<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Handler;

use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Handler\DtoHandlerInterface;
use MethorZ\Dto\Handler\DtoHandlerInvoker;
use MethorZ\Dto\Tests\Fixtures\Handler\TestBadReturnHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestDtoHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestNoInvokeHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestOneParameterHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRawResponseHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use MethorZ\Dto\Tests\Fixtures\Handler\TestResponseDto;
use MethorZ\Dto\Tests\Fixtures\Handler\TestScalarParameterHandler;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class DtoHandlerInvokerTest extends TestCase
{
    public function testResolvesTheDtoClassFromTheSecondParameter(): void
    {
        $handler = new TestDtoHandler(new TestResponseDto('x'));

        $this->assertSame(TestRequestDto::class, DtoHandlerInvoker::resolveDtoClass($handler));
    }

    public function testRejectsAHandlerWithoutInvoke(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('must provide an __invoke() method');

        DtoHandlerInvoker::resolveDtoClass(new TestNoInvokeHandler());
    }

    public function testRejectsAHandlerWithoutDtoParameter(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('must have at least 2 parameters');

        DtoHandlerInvoker::resolveDtoClass(new TestOneParameterHandler());
    }

    public function testRejectsADtoParameterWithoutClassType(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('must have a class type hint. Found: int');

        DtoHandlerInvoker::resolveDtoClass(new TestScalarParameterHandler());
    }

    public function testInvokePassesRequestAndDtoAndReturnsTheResponseDto(): void
    {
        $responseDto = new TestResponseDto('x');

        $result = DtoHandlerInvoker::invoke(
            new TestDtoHandler($responseDto),
            new ServerRequest('GET', '/'),
            new TestRequestDto('in'),
        );

        $this->assertSame($responseDto, $result);
    }

    public function testInvokeReturnsAResponseUnchanged(): void
    {
        $response = new Response(201);

        $result = DtoHandlerInvoker::invoke(
            new TestRawResponseHandler($response),
            new ServerRequest('GET', '/'),
            new TestRequestDto(),
        );

        $this->assertSame($response, $result);
    }

    public function testInvokeRejectsAHandlerThatCannotBeCalled(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('must provide a public __invoke() method');

        DtoHandlerInvoker::invoke(
            $this->createStub(DtoHandlerInterface::class),
            new ServerRequest('GET', '/'),
            new TestRequestDto(),
        );
    }

    public function testInvokeRejectsAReturnValueThatIsNeitherDtoNorResponse(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage(TestBadReturnHandler::class);

        DtoHandlerInvoker::invoke(
            new TestBadReturnHandler(),
            new ServerRequest('GET', '/'),
            new TestRequestDto(),
        );
    }
}
