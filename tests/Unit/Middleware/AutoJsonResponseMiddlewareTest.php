<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Middleware;

use MethorZ\Dto\Middleware\AutoJsonResponseMiddleware;
use MethorZ\Dto\Response\JsonResponseFactory;
use MethorZ\Dto\Tests\Fixtures\Response\TestResponseDto;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class AutoJsonResponseMiddlewareTest extends TestCase
{
    public function testPassesAResponseThroughUnchanged(): void
    {
        $psr17 = new Psr17Factory();
        $raw = $psr17->createResponse(202)->withHeader('X-Test', 'yes');
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($raw);

        $response = (new AutoJsonResponseMiddleware(new JsonResponseFactory($psr17, $psr17)))
            ->process(new ServerRequest('GET', '/'), $handler);

        $this->assertSame($raw, $response);
    }

    public function testConvertsAReturnValueThatIsAResponseDto(): void
    {
        $psr17 = new Psr17Factory();
        // A value that is a response DTO although typed as a response: only such a
        // value reaches the conversion, as PSR-15 handlers return ResponseInterface
        $dto = new TestResponseDto(201);
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($dto);

        $response = (new AutoJsonResponseMiddleware(new JsonResponseFactory($psr17, $psr17)))
            ->process(new ServerRequest('GET', '/'), $handler);

        $this->assertNotSame($dto, $response);
        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('{"id":7}', (string) $response->getBody());
    }
}
