<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Handler;

use MethorZ\Dto\Attribute\MapRequestTo;
use MethorZ\Dto\Handler\DtoHandlerInterface;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The DTO class comes from the attribute: the $dto parameter has no class type hint
 */
#[MapRequestTo(TestRequestDto::class, 'payload')]
final class TestMappedPipelineHandler implements DtoHandlerInterface, RequestHandlerInterface
{
    public ?object $receivedDto = null;

    public function __invoke(ServerRequestInterface $request, object $dto): ResponseInterface
    {
        $this->receivedDto = $dto;

        return new Response(201);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->receivedDto = $request->getAttribute('payload');

        return new Response(202);
    }
}
